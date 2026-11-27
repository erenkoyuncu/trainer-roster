<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Middleware\RoleMiddleware;
use App\Services\CalendarService;

/**
 * Takvim ekrani, JSON feed ve kisisel etkinlik CRUD.
 *
 * Gizlilik karari: kisisel takvim kayitlarina YALNIZ sahibi erisir.
 * Admin dahil hicbir rol baska kullanicinin kaydini goremez/duzenleyemez.
 *
 * Kullanici kimligi her zaman Auth uzerinden alinir; client'tan gelen
 * user_id hicbir sorguda kullanilmaz.
 */
class CalendarController
{
    /** @var CalendarService */
    private $calendar;

    public function __construct()
    {
        $this->calendar = new CalendarService();
    }

    /* ================================================================== */
    /* Takvim ekrani                                                       */
    /* ================================================================== */

    /**
     * Aylik mini grid + secili gunun ajandasi.
     * Ay navigasyonu server tarafinda (?month=YYYY-MM), gun secimi client tarafinda.
     */
    public function index(Request $request): void
    {
        RoleMiddleware::authenticated();

        $user = Auth::user();

        $month = $this->resolveMonth((string) $request->input('month', ''));
        $selected = $this->resolveSelectedDay((string) $request->input('day', ''), $month);

        $range = $this->calendar->resolveRange(
            $month . '-01',
            $this->lastDayOfMonth($month)
        );

        $items = $range === null ? [] : $this->calendar->feed($user, $range['start'], $range['end']);

        View::render('calendar.index', [
            'title' => t('Takvim'),
            'month' => $month,
            'selected' => $selected,
            'today' => business_today(),
            'itemsByDay' => $this->groupByDay($items),
            'prevMonth' => $this->shiftMonth($month, -1),
            'nextMonth' => $this->shiftMonth($month, 1),
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
        ]);
    }

    /**
     * JSON feed — native/WebView istemcisi ve programatik kullanim icin.
     *
     * GET /calendar/feed?start=YYYY-MM-DD&end=YYYY-MM-DD
     */
    public function feed(Request $request): void
    {
        RoleMiddleware::authenticated();

        $start = (string) $request->input('start', business_today());
        $end = (string) $request->input('end', business_today());

        $range = $this->calendar->resolveRange($start, $end);

        if ($range === null) {
            Response::error(t('Geçersiz tarih aralığı.'), $this->calendar->errors(), 422);
        }

        $items = $this->calendar->feed(Auth::user(), $range['start'], $range['end']);

        Response::success(t('Takvim verisi.'), [
            'start' => $range['start_date'],
            'end' => $range['end_date'],
            'count' => count($items),
            'items' => $items,
        ]);
    }

    /* ================================================================== */
    /* Kisisel etkinlik CRUD                                               */
    /* ================================================================== */

    public function create(Request $request): void
    {
        RoleMiddleware::authenticated();

        View::render('calendar.events.create', [
            'title' => t('Yeni Etkinlik'),
            'back' => '/calendar',
            'csrf' => Csrf::token(),
            'errors' => Flash::pull('errors', []),
            'old' => Flash::pull('old', []),
        ]);
    }

    public function store(Request $request): void
    {
        RoleMiddleware::authenticated();
        Csrf::requireValid($request);

        $input = $request->all();

        // user_id formdan alinmaz.
        $eventId = $this->calendar->create($input, (int) Auth::id());

        if ($eventId === null) {
            Flash::withInput($this->calendar->errors(), $input);
            redirect(url('/calendar/events/create'));
        }

        Flash::success(t('Etkinlik oluşturuldu.'));
        redirect(url('/calendar/events/' . $eventId));
    }

    public function show(Request $request, array $params): void
    {
        RoleMiddleware::authenticated();

        $event = $this->requireOwned((int) ($params['id'] ?? 0));

        View::render('calendar.events.show', [
            'title' => $event['title'],
            'back' => '/calendar',
            'csrf' => Csrf::token(),
            'event' => $event,
            'success' => Flash::pull('success'),
            'error' => Flash::pull('error'),
        ]);
    }

    public function edit(Request $request, array $params): void
    {
        RoleMiddleware::authenticated();

        $event = $this->requireOwned((int) ($params['id'] ?? 0));

        View::render('calendar.events.edit', [
            'title' => t('Etkinliği Düzenle'),
            'back' => '/calendar/events/' . (int) $event['id'],
            'csrf' => Csrf::token(),
            'event' => $event,
            'errors' => Flash::pull('errors', []),
            'old' => Flash::pull('old', []),
        ]);
    }

    public function update(Request $request, array $params): void
    {
        RoleMiddleware::authenticated();
        Csrf::requireValid($request);

        $event = $this->requireOwned((int) ($params['id'] ?? 0));
        $input = $request->all();

        if (!$this->calendar->update((int) $event['id'], $input)) {
            Flash::withInput($this->calendar->errors(), $input);
            redirect(url('/calendar/events/' . (int) $event['id'] . '/edit'));
        }

        Flash::success(t('Etkinlik güncellendi.'));
        redirect(url('/calendar/events/' . (int) $event['id']));
    }

    /**
     * Durum degisimi (active / completed / cancelled). Hard delete yoktur.
     */
    public function updateStatus(Request $request, array $params): void
    {
        RoleMiddleware::authenticated();
        Csrf::requireValid($request);

        $event = $this->requireOwned((int) ($params['id'] ?? 0));

        if (!$this->calendar->setStatus((int) $event['id'], (string) $request->input('status', ''))) {
            Flash::error($this->calendar->firstError() ?? t('Etkinlik durumu güncellenemedi.'));
        } else {
            Flash::success(t('Etkinlik durumu güncellendi.'));
        }

        redirect(url('/calendar/events/' . (int) $event['id']));
    }

    /* ================================================================== */
    /* Yardimcilar                                                         */
    /* ================================================================== */

    /**
     * Etkinligi bulur ve sahiplik dogrular.
     *
     * Baskasinin kaydinda 403 doner; etkinligin basligi veya aciklamasi
     * hata ekranina hicbir sekilde sizmaz.
     */
    private function requireOwned(int $eventId): array
    {
        $event = $this->calendar->find($eventId);

        if (!$event) {
            http_response_code(404);
            View::render('errors.404', [], 'app');
            exit;
        }

        if (!$this->calendar->isOwner($event, (int) Auth::id())) {
            Auth::forbidden();
        }

        return $event;
    }

    /**
     * Takvim item'larini Europe/Istanbul gunune gore grupla.
     */
    private function groupByDay(array $items): array
    {
        $grouped = [];

        foreach ($items as $item) {
            $day = local_datetime($item['start_at'], 'Y-m-d');

            if ($day === '') {
                continue;
            }

            $grouped[$day][] = $item;
        }

        return $grouped;
    }

    private function resolveMonth(string $month): string
    {
        if (preg_match('#^\d{4}-\d{2}$#', $month)) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $month . '-01');

            if ($date && $date->format('Y-m') === $month) {
                return $month;
            }
        }

        return substr(business_today(), 0, 7);
    }

    /**
     * Secili gun; verilmemisse bugun (ay icindeyse) veya ayin ilk gunu.
     */
    private function resolveSelectedDay(string $day, string $month): string
    {
        if (preg_match('#^\d{4}-\d{2}-\d{2}$#', $day)) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day);

            if ($date && $date->format('Y-m-d') === $day && strpos($day, $month) === 0) {
                return $day;
            }
        }

        $today = business_today();

        return strpos($today, $month) === 0 ? $today : $month . '-01';
    }

    private function lastDayOfMonth(string $month): string
    {
        return date('Y-m-t', strtotime($month . '-01'));
    }

    private function shiftMonth(string $month, int $delta): string
    {
        $sign = $delta >= 0 ? '+' : '-';

        return date('Y-m', strtotime($month . '-01 ' . $sign . abs($delta) . ' month'));
    }
}
