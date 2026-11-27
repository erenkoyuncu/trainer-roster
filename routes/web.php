<?php

use App\Controllers\AdminAssignmentController;
use App\Controllers\AdminUserController;
use App\Controllers\AppointmentController;
use App\Controllers\AuthController;
use App\Controllers\CalendarController;
use App\Controllers\CreditController;
use App\Controllers\DashboardController;
use App\Controllers\HomeController;
use App\Controllers\LessonController;
use App\Controllers\MeasurementController;
use App\Controllers\MemberController;
use App\Controllers\NoteController;
use App\Controllers\NutritionController;
use App\Controllers\ProfileController;
use App\Controllers\ReportController;
use App\Controllers\TrainerNoteController;

$router->get('/', [HomeController::class, 'index']);

/* Authentication */
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->post('/locale', [\App\Controllers\LocaleController::class, 'update']);
$router->post('/logout', [AuthController::class, 'logout']);

/* Dashboard — role'e gore view secilir */
$router->get('/dashboard', [DashboardController::class, 'index']);

/* Ortak ekranlar */
/* Takvim
   Dersler calendar_events e KOPYALANMAZ; feed goruntuleme sirasinda birlestirilir.
   Statik /calendar/events/create route u {id} pattern inden ONCE tanimlanmalidir. */
$router->get('/calendar', [CalendarController::class, 'index']);
$router->get('/calendar/feed', [CalendarController::class, 'feed']);
$router->get('/calendar/events/create', [CalendarController::class, 'create']);
$router->post('/calendar/events', [CalendarController::class, 'store']);
$router->get('/calendar/events/{id}', [CalendarController::class, 'show']);
$router->get('/calendar/events/{id}/edit', [CalendarController::class, 'edit']);
$router->post('/calendar/events/{id}', [CalendarController::class, 'update']);
$router->post('/calendar/events/{id}/status', [CalendarController::class, 'updateStatus']);
/* Self-service profil (Phase 10) - URL'de kullanici id'si YOKTUR.
   Kimlik her zaman Auth::id()'den gelir; role/status bu akista degistirilemez.
   Statik /profile/edit ve /profile/password once tanimlanir. */
/* Raporlar (Phase 11) - role gore dispatch; kapsam request'ten degistirilemez.
   Tek kullanici girdisi tarih araligidir. Salt okunur (GET). */
$router->get('/reports', [ReportController::class, 'index']);

$router->get('/profile', [ProfileController::class, 'index']);
$router->get('/profile/edit', [ProfileController::class, 'edit']);
$router->post('/profile', [ProfileController::class, 'update']);
$router->get('/profile/password', [ProfileController::class, 'passwordForm']);
$router->post('/profile/password', [ProfileController::class, 'updatePassword']);

/* Member alani */
/* Beslenme — yazma yetkisi yalniz verinin sahibi uyede */
$router->get('/nutrition', [NutritionController::class, 'index']);
$router->get('/nutrition/edit', [NutritionController::class, 'edit']);
$router->get('/nutrition/history', [NutritionController::class, 'history']);
$router->post('/nutrition', [NutritionController::class, 'store']);
/* Olcumler — yazma yetkisi yalniz verinin sahibi uyede.
   Statik /measurements/create route u {id} pattern inden ONCE tanimlanmalidir. */
$router->get('/measurements', [MeasurementController::class, 'index']);
$router->get('/measurements/create', [MeasurementController::class, 'create']);
$router->post('/measurements', [MeasurementController::class, 'store']);
$router->get('/measurements/{id}', [MeasurementController::class, 'show']);
$router->get('/measurements/{id}/edit', [MeasurementController::class, 'edit']);
$router->post('/measurements/{id}', [MeasurementController::class, 'update']);
/* Kisisel notlar (Phase 9) - TAMAMEN owner-private.
   Rol farketmeksizin herkes yalniz KENDI notunu gorur; trainer/admin baska
   kullanicinin kisisel notuna erisemez.
   Statik /notes/create route u {id} pattern inden ONCE tanimlanmalidir. */
$router->get('/notes', [NoteController::class, 'index']);
$router->get('/notes/create', [NoteController::class, 'create']);
$router->post('/notes', [NoteController::class, 'store']);
$router->get('/notes/{id}', [NoteController::class, 'show']);
$router->get('/notes/{id}/edit', [NoteController::class, 'edit']);
$router->post('/notes/{id}', [NoteController::class, 'update']);
$router->post('/notes/{id}/pin', [NoteController::class, 'pin']);

/* Trainer alani */
$router->get('/members', [MemberController::class, 'index']);
$router->get('/members/{id}', [MemberController::class, 'show']);
$router->get('/members/{id}/nutrition', [MemberController::class, 'nutrition']);
$router->get('/members/{id}/measurements', [MemberController::class, 'measurements']);

/* PT notlari (Phase 9) - trainer'in uye HAKKINDA tuttugu notlar.
   Trainer: yalniz kendi notlari (trainer_id = Auth::id()).
   Admin: salt okunur, yazamaz. Uye: 403. */
$router->get('/members/{id}/trainer-notes', [TrainerNoteController::class, 'index']);
$router->post('/members/{id}/trainer-notes', [TrainerNoteController::class, 'store']);
$router->get('/members/{id}/trainer-notes/{noteId}/edit', [TrainerNoteController::class, 'edit']);
$router->post('/members/{id}/trainer-notes/{noteId}', [TrainerNoteController::class, 'update']);

/* Paketler, kredi defteri ve katilim gecmisi (Phase 8.5)
   Yazma: trainer (atanmis uye) + admin. Uye kendi kredisini degistiremez. */
$router->get('/members/{id}/packages', [CreditController::class, 'packages']);
$router->post('/members/{id}/packages', [CreditController::class, 'storePackage']);
$router->post('/members/{id}/credits/adjust', [CreditController::class, 'adjust']);
$router->post('/members/{id}/packages/{packageId}/cancel', [CreditController::class, 'cancelPackage']);
$router->get('/members/{id}/credits', [CreditController::class, 'credits']);
$router->get('/members/{id}/lesson-history', [CreditController::class, 'lessonHistory']);

/* Uye kendi salt-okunur ekranlari */
$router->get('/packages', [CreditController::class, 'myPackages']);
$router->get('/credit-history', [CreditController::class, 'myCredits']);
$router->get('/lesson-history', [CreditController::class, 'myLessonHistory']);

/* Dersler
   /lessons role e gore dispatch edilir (trainer/admin yonetim, member salt-okunur).
   Statik /lessons/create route u {id} pattern inden ONCE tanimlanmalidir. */
/* Hizli randevu (private lesson) ve haftalik program (Phase 8.6)
   Statik route lar {id} pattern lerinden ONCE tanimlanir. */
$router->get('/schedule', [AppointmentController::class, 'schedule']);
$router->get('/appointments/create', [AppointmentController::class, 'create']);
$router->post('/appointments', [AppointmentController::class, 'store']);

$router->get('/lessons', [LessonController::class, 'index']);
$router->get('/lessons/create', [LessonController::class, 'create']);
$router->post('/lessons', [LessonController::class, 'store']);
$router->get('/lessons/{id}', [LessonController::class, 'show']);
$router->get('/lessons/{id}/edit', [LessonController::class, 'edit']);
$router->post('/lessons/{id}', [LessonController::class, 'update']);
$router->post('/lessons/{id}/status', [LessonController::class, 'updateStatus']);
$router->post('/lessons/{id}/members', [LessonController::class, 'addParticipant']);
$router->post('/lessons/{id}/members/{memberId}/status', [LessonController::class, 'updateParticipantStatus']);

/* Admin — kullanici yonetimi */
$router->get('/admin/users', [AdminUserController::class, 'index']);
$router->get('/admin/users/create', [AdminUserController::class, 'create']);
$router->post('/admin/users', [AdminUserController::class, 'store']);
$router->get('/admin/users/{id}/edit', [AdminUserController::class, 'edit']);
$router->post('/admin/users/{id}', [AdminUserController::class, 'update']);

/* Admin — egitmen atamalari */
$router->get('/admin/assignments', [AdminAssignmentController::class, 'index']);
$router->post('/admin/assignments', [AdminAssignmentController::class, 'store']);
$router->post('/admin/assignments/{id}/status', [AdminAssignmentController::class, 'updateStatus']);
