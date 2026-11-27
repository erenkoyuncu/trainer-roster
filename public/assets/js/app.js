/**
 * TrainerRoster
 *
 * Bu fazda tek davranis bottom sheet ac/kapat.
 * Framework yok, inline JS yok, harici bagimlilik yok.
 */
(function () {
    'use strict';

    document.documentElement.classList.add('js-ready');

    var openSheet = null;
    var lastTrigger = null;

    /* ------------------------------------------------------------------
       TEMA MOTORU
       Iki bagimsiz eksen:
         appearance  system | light | dark   -> data-theme (cozulmus mod)
         colorTheme  8 preset                -> data-color-theme
       Secim aninda uygulanir; kaydet butonu yoktur. Kaynak degerler CSS
       preset bloklarindan okunur, JS'te renk sabiti tutulmaz.
       ------------------------------------------------------------------ */
    var APPEARANCE_KEY = 'gym-appearance';
    var COLOR_KEY = 'gym-color-theme';
    var APPEARANCES = ['system', 'light', 'dark'];

    var darkMedia = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

    function readStore(key) {
        try {
            return localStorage.getItem(key);
        } catch (error) {
            return null;
        }
    }

    function writeStore(key, value) {
        try {
            localStorage.setItem(key, value);
        } catch (error) {
            /* Sikilastirilmis WebView'larda storage kapali olabilir. */
        }
    }

    function storedAppearance() {
        var value = readStore(APPEARANCE_KEY);
        return APPEARANCES.indexOf(value) !== -1 ? value : 'system';
    }

    function storedColorTheme() {
        var value = readStore(COLOR_KEY);
        if (!value) {
            return document.documentElement.getAttribute('data-color-theme') || 'community';
        }
        return value;
    }

    function resolveMode(appearance) {
        if (appearance === 'light' || appearance === 'dark') {
            return appearance;
        }
        return darkMedia && darkMedia.matches ? 'dark' : 'light';
    }

    /* meta theme-color, aktif temanin gercek zemininden okunur. */
    function syncThemeColor() {
        var meta = document.querySelector('meta[data-theme-color]');
        if (!meta) {
            return;
        }

        var bg = getComputedStyle(document.documentElement)
            .getPropertyValue('--app-bg')
            .trim();

        if (bg) {
            meta.setAttribute('content', bg);
        }
    }

    function syncThemeControls(appearance, mode, color) {
        var i;

        var modeInputs = document.querySelectorAll('[data-appearance-option]');
        for (i = 0; i < modeInputs.length; i++) {
            var isMode = modeInputs[i].value === appearance;
            modeInputs[i].checked = isMode;
            modeInputs[i].setAttribute('aria-checked', isMode ? 'true' : 'false');
        }

        var colorInputs = document.querySelectorAll('[data-color-theme-option]');
        for (i = 0; i < colorInputs.length; i++) {
            var isColor = colorInputs[i].value === color;
            colorInputs[i].checked = isColor;
            colorInputs[i].setAttribute('aria-checked', isColor ? 'true' : 'false');
        }

        var toggles = document.querySelectorAll('[data-theme-toggle]');
        for (i = 0; i < toggles.length; i++) {
            toggles[i].setAttribute('aria-label', mode === 'dark' ? (document.documentElement.lang === 'tr' ? 'Açık temaya geç' : 'Switch to light theme') : (document.documentElement.lang === 'tr' ? 'Koyu temaya geç' : 'Switch to dark theme'));
            toggles[i].setAttribute('title', mode === 'dark' ? (document.documentElement.lang === 'tr' ? 'Açık tema' : 'Light theme') : (document.documentElement.lang === 'tr' ? 'Koyu tema' : 'Dark theme'));
            toggles[i].setAttribute('data-theme-state', mode);
        }
    }

    function applyTheme(appearance, color, persist) {
        var root = document.documentElement;
        var mode = resolveMode(appearance);

        root.setAttribute('data-appearance', appearance);
        root.setAttribute('data-theme', mode);
        root.setAttribute('data-color-theme', color);
        root.style.colorScheme = mode;

        if (persist) {
            writeStore(APPEARANCE_KEY, appearance);
            writeStore(COLOR_KEY, color);
        }

        syncThemeColor();
        syncThemeControls(appearance, mode, color);
    }

    function currentAppearance() {
        var value = document.documentElement.getAttribute('data-appearance');
        return APPEARANCES.indexOf(value) !== -1 ? value : storedAppearance();
    }

    function currentColorTheme() {
        return document.documentElement.getAttribute('data-color-theme') || storedColorTheme();
    }

    applyTheme(storedAppearance(), storedColorTheme(), false);

    /* Header'daki kucuk buton: acik/koyu arasinda hizli gecis. */
    document.addEventListener('click', function (event) {
        var toggle = closestMatch(event.target, '[data-theme-toggle]');
        if (!toggle) {
            return;
        }

        var mode = resolveMode(currentAppearance());
        applyTheme(mode === 'dark' ? 'light' : 'dark', currentColorTheme(), true);
    });

    /* Login'deki kisayol: preset listesinde sirayla ilerler. */
    document.addEventListener('click', function (event) {
        var cycle = closestMatch(event.target, '[data-color-theme-cycle]');
        if (!cycle) {
            return;
        }

        var order = (cycle.getAttribute('data-color-theme-cycle') || '').split(',');
        if (order.length < 2) {
            return;
        }

        var index = order.indexOf(currentColorTheme());
        applyTheme(currentAppearance(), order[(index + 1) % order.length], true);
    });

    /* Picker: secim aninda uygulanir, kaydet adimi yok. */
    document.addEventListener('change', function (event) {
        var target = event.target;
        if (!target || target.nodeName !== 'INPUT') {
            return;
        }

        if (target.hasAttribute('data-appearance-option')) {
            applyTheme(target.value, currentColorTheme(), true);
        } else if (target.hasAttribute('data-color-theme-option')) {
            applyTheme(currentAppearance(), target.value, true);
        }
    });

    /* system modunda isletim sistemi tercihi degisince aninda takip edilir. */
    if (darkMedia) {
        var onSystemChange = function () {
            if (currentAppearance() === 'system') {
                applyTheme('system', currentColorTheme(), false);
            }
        };

        if (typeof darkMedia.addEventListener === 'function') {
            darkMedia.addEventListener('change', onSystemChange);
        } else if (typeof darkMedia.addListener === 'function') {
            darkMedia.addListener(onSystemChange);
        }
    }

    function triggersFor(sheetId) {
        return document.querySelectorAll('[data-sheet-open="' + sheetId + '"]');
    }

    function setExpanded(sheetId, expanded) {
        var triggers = triggersFor(sheetId);

        for (var i = 0; i < triggers.length; i++) {
            triggers[i].setAttribute('aria-expanded', expanded ? 'true' : 'false');
        }
    }

    function open(sheet, trigger) {
        if (!sheet || openSheet === sheet) {
            return;
        }

        close();

        sheet.hidden = false;
        document.body.classList.add('is-sheet-open');
        setExpanded(sheet.id, true);

        openSheet = sheet;
        lastTrigger = trigger || null;

        var focusable = sheet.querySelector('a[href], button:not([disabled])');

        if (focusable) {
            focusable.focus();
        }
    }

    function close() {
        if (!openSheet) {
            return;
        }

        openSheet.hidden = true;
        document.body.classList.remove('is-sheet-open');
        setExpanded(openSheet.id, false);

        openSheet = null;

        if (lastTrigger) {
            lastTrigger.focus();
            lastTrigger = null;
        }
    }

    /**
     * Eski WebView surumlerinde Element.closest bulunmayabilir.
     */
    function closestMatch(node, selector) {
        while (node && node.nodeType === 1) {
            if (node.matches ? node.matches(selector) : false) {
                return node;
            }

            node = node.parentElement;
        }

        return null;
    }

    /**
     * "27 Ağustos 2026, Perşembe" — takvim ve haftalik program ortak kullanir.
     * strict mode blok kapsamli oldugu icin IIFE seviyesinde tanimlanir.
     */
    var monthNames = document.documentElement.lang === 'en' ? ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'] : [
        'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran',
        'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'
    ];
    var dayNames = document.documentElement.lang === 'en' ? ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] : ['Pazar', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi'];

    function longDate(iso) {
        var parts = iso.split('-');
        var date = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));

        return date.getDate() + ' ' + monthNames[date.getMonth()] + ' '
            + date.getFullYear() + ', ' + dayNames[date.getDay()];
    }

    document.addEventListener('click', function (event) {
        var trigger = closestMatch(event.target, '[data-sheet-open]');

        if (trigger) {
            event.preventDefault();

            var sheet = document.getElementById(trigger.getAttribute('data-sheet-open'));

            if (sheet === openSheet) {
                close();
            } else {
                open(sheet, trigger);
            }

            return;
        }

        if (closestMatch(event.target, '[data-sheet-close]')) {
            event.preventDefault();
            close();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' || event.key === 'Esc') {
            close();
        }
    });

    /**
     * Admin kullanici formunda role gore profil alanlarini gosterir.
     *
     * Bu YALNIZ gorunum kolayligidir; hangi profil alanlarinin kabul
     * edilecegine her zaman backend karar verir (UserService::validate).
     */
    function syncRoleFields(form) {
        var select = form.querySelector('[data-role-select]');

        if (!select) {
            return;
        }

        var groups = form.querySelectorAll('[data-role-fields]');

        for (var i = 0; i < groups.length; i++) {
            groups[i].hidden = groups[i].getAttribute('data-role-fields') !== select.value;
        }
    }

    var userForms = document.querySelectorAll('[data-user-form]');

    for (var i = 0; i < userForms.length; i++) {
        (function (form) {
            syncRoleFields(form);

            form.addEventListener('change', function (event) {
                if (event.target && event.target.hasAttribute('data-role-select')) {
                    syncRoleFields(form);
                }
            });
        }(userForms[i]));
    }

    /**
     * Ders formunda tipe gore alanlari gosterir.
     *
     * Yine yalniz gorunum: ozel derste kapasitenin 1 olmasi ve ozel ders
     * uye kurallari backend'de zorunlu kilinir (LessonService).
     */
    function syncLessonType(form) {
        var select = form.querySelector('[data-lesson-type]');

        if (!select) {
            return;
        }

        var isPrivate = select.value === 'private';
        var capacity = form.querySelector('[data-capacity-field]');
        var privateOnly = form.querySelector('[data-private-only]');

        if (capacity) {
            capacity.hidden = isPrivate;

            var input = capacity.querySelector('input[name="capacity"]');

            if (input) {
                input.value = isPrivate ? '1' : (input.value === '1' ? '10' : input.value);
            }
        }

        if (privateOnly) {
            privateOnly.hidden = !isPrivate;
        }
    }

    var lessonForms = document.querySelectorAll('[data-lesson-form]');

    for (var j = 0; j < lessonForms.length; j++) {
        (function (form) {
            syncLessonType(form);

            form.addEventListener('change', function (event) {
                if (event.target && event.target.hasAttribute('data-lesson-type')) {
                    syncLessonType(form);
                }
            });
        }(lessonForms[j]));
    }

    /**
     * Geri alinamaz islemler icin onay.
     *
     * data-confirm tasiyan form gonderilmeden once kullaniciya sorulur.
     * JS kapaliysa form yine calisir; asil kural backend'dedir.
     */
    document.addEventListener('submit', function (event) {
        var form = closestMatch(event.target, '[data-confirm]');

        if (!form) {
            return;
        }

        if (!window.confirm(form.getAttribute('data-confirm'))) {
            event.preventDefault();
        }
    });

    /**
     * Sure secimi gorsel senkronu.
     *
     * Secili kutunun cercevesi radio ile ayni kalir. Gecerli sure listesi
     * her zaman backend'de dogrulanir (AppointmentController::DURATIONS).
     */
    var durationGroup = document.querySelector('[data-duration]');

    if (durationGroup) {
        durationGroup.addEventListener('change', function () {
            var options = durationGroup.querySelectorAll('.duration__option');

            for (var i = 0; i < options.length; i++) {
                var radio = options[i].querySelector('input[type="radio"]');
                options[i].classList.toggle('is-selected', !!radio && radio.checked);
            }
        });
    }

    /**
     * Haftalik program gun secimi.
     *
     * Haftanin tum gunleri sunucuda render edilir; gun degistirmek yalniz
     * gorunur paneli degistirir. Hafta navigasyonu normal linktir.
     */
    var schedule = document.querySelector('[data-schedule]');

    if (schedule) {
        var scheduleTitle = document.querySelector('[data-schedule-title]');
        var scheduleEmpty = document.querySelector('[data-schedule-empty]');

        schedule.addEventListener('click', function (event) {
            var cell = closestMatch(event.target, '[data-schedule-day]');

            if (!cell) {
                return;
            }

            var iso = cell.getAttribute('data-schedule-day');
            var days = schedule.querySelectorAll('[data-schedule-day]');

            for (var i = 0; i < days.length; i++) {
                var match = days[i].getAttribute('data-schedule-day') === iso;
                days[i].classList.toggle('is-selected', match);
                days[i].setAttribute('aria-pressed', match ? 'true' : 'false');
            }

            var panels = document.querySelectorAll('[data-schedule-for]');
            var found = false;

            for (var k = 0; k < panels.length; k++) {
                var isMatch = panels[k].getAttribute('data-schedule-for') === iso;
                panels[k].hidden = !isMatch;

                if (isMatch) {
                    found = true;
                }
            }

            if (scheduleEmpty) {
                scheduleEmpty.hidden = found;
            }

            if (scheduleTitle) {
                scheduleTitle.textContent = longDate(iso);
            }
        });
    }

    /**
     * Takvim gun secimi.
     *
     * Ayin tum gunleri sunucuda render edilir; gun degistirmek yalniz
     * gorunur ajanda panelini degistirir, yeni istek atilmaz.
     * Ay navigasyonu normal link ile sunucu tarafinda yapilir.
     */
    var calendar = document.querySelector('[data-calendar]');

    if (calendar) {
        var agendaTitle = document.querySelector('[data-agenda-title]');
        var emptyPanel = document.querySelector('[data-agenda-empty]');

        function selectDay(iso) {
            var cells = calendar.querySelectorAll('[data-calendar-day]');

            for (var i = 0; i < cells.length; i++) {
                var isMatch = cells[i].getAttribute('data-calendar-day') === iso;
                cells[i].classList.toggle('is-selected', isMatch);
                cells[i].setAttribute('aria-pressed', isMatch ? 'true' : 'false');
            }

            var panels = document.querySelectorAll('[data-agenda-for]');
            var found = false;

            for (var k = 0; k < panels.length; k++) {
                var match = panels[k].getAttribute('data-agenda-for') === iso;
                panels[k].hidden = !match;

                if (match) {
                    found = true;
                }
            }

            if (emptyPanel) {
                emptyPanel.hidden = found;
            }

            if (agendaTitle) {
                agendaTitle.textContent = longDate(iso);
            }
        }

        calendar.addEventListener('click', function (event) {
            var cell = closestMatch(event.target, '[data-calendar-day]');

            if (cell) {
                selectDay(cell.getAttribute('data-calendar-day'));
            }
        });
    }
}());
