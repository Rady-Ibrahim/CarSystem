(function () {
    'use strict';

    var THEME_KEY = 'admin-theme';
    var currentTheme = 'dark';

    function getStoredTheme() {
        try {
            return window.localStorage.getItem(THEME_KEY);
        } catch (error) {
            return null;
        }
    }

    function storeTheme(theme) {
        try {
            window.localStorage.setItem(THEME_KEY, theme);
        } catch (error) {
            // Storage may be unavailable in private mode.
        }
    }

    function applyTheme(theme) {
        currentTheme = theme === 'light' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', currentTheme);

        var themeColor = document.querySelector('meta[name="theme-color"]');
        if (themeColor) {
            themeColor.setAttribute('content', currentTheme === 'light' ? '#f4f6fb' : '#0a0f1c');
        }

        return currentTheme;
    }

    function syncThemeButtons() {
        document.querySelectorAll('[data-theme-toggle]').forEach(function (button) {
            var next = currentTheme === 'dark' ? 'الوضع الفاتح' : 'الوضع الداكن';
            button.setAttribute('aria-label', 'التبديل إلى ' + next);
            button.setAttribute('aria-pressed', currentTheme === 'light' ? 'true' : 'false');
            button.setAttribute('title', 'التبديل إلى ' + next);
        });
    }

    applyTheme(getStoredTheme() || 'dark');

    function init() {
        var pendingForm = null;
        var confirmDialog = document.getElementById('confirm-dialog');
        var confirmMessage = document.getElementById('confirm-message');
        var confirmTitle = document.getElementById('confirm-title');
        var confirmSubmit = document.getElementById('confirm-submit');
        var lightboxDialog = document.getElementById('lightbox');
        var lightboxImage = document.getElementById('lightbox-image');
        var lightboxCaption = document.getElementById('lightbox-caption');

        syncThemeButtons();

        function openDialog(dialog) {
            if (!dialog || dialog.open) {
                return;
            }

            if (typeof dialog.showModal === 'function') {
                dialog.showModal();
            } else {
                dialog.setAttribute('open', 'open');
            }

            document.documentElement.classList.add('has-modal');
        }

        function closeDialog(dialog) {
            if (!dialog) {
                return;
            }

            if (typeof dialog.close === 'function') {
                dialog.close();
            } else {
                dialog.removeAttribute('open');
            }
        }

        function syncModalState() {
            if (document.querySelector('dialog[open]')) {
                document.documentElement.classList.add('has-modal');
            } else {
                document.documentElement.classList.remove('has-modal');
            }
        }

        function setLoading(form, loading) {
            if (!form) {
                return;
            }

            var button = form.querySelector('button[type="submit"], input[type="submit"]');

            if (!button) {
                return;
            }

            if (loading) {
                button.classList.add('is-loading');
                button.setAttribute('aria-disabled', 'true');
                form.setAttribute('aria-busy', 'true');
            } else {
                button.classList.remove('is-loading');
                button.removeAttribute('aria-disabled');
                form.removeAttribute('aria-busy');
            }
        }

        function setSidebar(open) {
            document.body.classList.toggle('sidebar-open', open);

            document.querySelectorAll('[data-sidebar-toggle]').forEach(function (button) {
                button.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
        }

        document.addEventListener('click', function (event) {
            var target = event.target;

            if (!(target instanceof Element)) {
                return;
            }

            var themeButton = target.closest('[data-theme-toggle]');
            if (themeButton) {
                currentTheme = applyTheme(currentTheme === 'dark' ? 'light' : 'dark');
                storeTheme(currentTheme);
                syncThemeButtons();
                return;
            }

            var opener = target.closest('[data-modal-open]');
            if (opener) {
                event.preventDefault();
                var dialogId = opener.getAttribute('data-modal-open') || '';
                openDialog(document.getElementById(dialogId.replace(/^#/, '')));
                return;
            }

            var closer = target.closest('[data-modal-close]');
            if (closer) {
                event.preventDefault();
                closeDialog(closer.closest('dialog'));
                return;
            }

            var lightboxTrigger = target.closest('[data-lightbox]');
            if (lightboxTrigger && lightboxDialog && lightboxImage) {
                event.preventDefault();
                var src = lightboxTrigger.getAttribute('data-lightbox') || lightboxTrigger.getAttribute('href') || '';
                lightboxImage.setAttribute('src', src);
                lightboxImage.setAttribute('alt', lightboxTrigger.getAttribute('data-lightbox-alt') || 'صورة الإعلان');
                if (lightboxCaption) {
                    lightboxCaption.textContent = lightboxTrigger.getAttribute('data-lightbox-caption') || '';
                }
                openDialog(lightboxDialog);
                return;
            }

            var passwordButton = target.closest('[data-password-toggle]');
            if (passwordButton) {
                var inputId = passwordButton.getAttribute('data-password-toggle');
                var input = inputId
                    ? document.getElementById(inputId)
                    : (passwordButton.closest('.input-group') || document).querySelector('input');

                if (input) {
                    var visible = input.type === 'password';
                    input.type = visible ? 'text' : 'password';
                    passwordButton.classList.toggle('is-visible', visible);
                    passwordButton.setAttribute('aria-pressed', visible ? 'true' : 'false');
                    passwordButton.setAttribute('aria-label', visible ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور');
                }
                return;
            }

            var alertCloser = target.closest('[data-alert-close]');
            if (alertCloser) {
                var alert = alertCloser.closest('.alert');
                if (alert) {
                    alert.classList.add('is-hiding');
                    window.setTimeout(function () {
                        alert.remove();
                    }, 180);
                }
                return;
            }

            if (target.closest('[data-sidebar-toggle]')) {
                setSidebar(!document.body.classList.contains('sidebar-open'));
                return;
            }

            if (target.closest('[data-sidebar-close]') || target.closest('[data-sidebar-overlay]')) {
                setSidebar(false);
                return;
            }

            if (target.closest('.sidebar .nav-link') && window.matchMedia('(max-width: 1024px)').matches) {
                setSidebar(false);
            }
        });

        document.querySelectorAll('dialog').forEach(function (dialog) {
            dialog.addEventListener('click', function (event) {
                if (event.target === dialog) {
                    closeDialog(dialog);
                }
            });

            dialog.addEventListener('close', function () {
                if (dialog === confirmDialog && pendingForm) {
                    pendingForm = null;
                }

                if (dialog === lightboxDialog && lightboxImage) {
                    lightboxImage.removeAttribute('src');
                }

                syncModalState();
            });

            dialog.addEventListener('cancel', function () {
                if (dialog === confirmDialog) {
                    pendingForm = null;
                }
            });
        });

        document.addEventListener('submit', function (event) {
            var form = event.target;

            if (!(form instanceof HTMLFormElement)) {
                return;
            }

            var message = form.getAttribute('data-confirm');

            if (message && form.getAttribute('data-confirmed') !== '1') {
                if (!confirmDialog || !confirmMessage || typeof confirmDialog.showModal !== 'function') {
                    if (!window.confirm(message)) {
                        event.preventDefault();
                    }
                    return;
                }

                event.preventDefault();
                pendingForm = form;
                confirmMessage.textContent = message;

                if (confirmTitle) {
                    confirmTitle.textContent = form.getAttribute('data-confirm-title') || 'تأكيد الإجراء';
                }

                if (confirmSubmit) {
                    var label = form.getAttribute('data-confirm-button') || 'تأكيد';
                    var tone = form.getAttribute('data-confirm-tone') || 'danger';
                    var toneClass = tone === 'warning' ? 'btn-warning' : (tone === 'primary' ? 'btn-primary' : 'btn-danger');
                    confirmSubmit.textContent = label;
                    confirmSubmit.className = 'btn ' + toneClass;
                }

                openDialog(confirmDialog);
                return;
            }

            if (form.getAttribute('data-confirmed') === '1') {
                form.removeAttribute('data-confirmed');
            }

            if (form.method && form.method.toLowerCase() === 'post' && !form.hasAttribute('data-no-loading')) {
                setLoading(form, true);
            }
        });

        if (confirmDialog && confirmSubmit) {
            confirmSubmit.addEventListener('click', function () {
                var form = pendingForm;
                pendingForm = null;

                if (form) {
                    form.setAttribute('data-confirmed', '1');
                    setLoading(form, true);
                }

                closeDialog(confirmDialog);

                if (form) {
                    HTMLFormElement.prototype.submit.call(form);
                }
            });
        }

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && document.body.classList.contains('sidebar-open') && !document.querySelector('dialog[open]')) {
                setSidebar(false);
            }
        });

        var autoOpen = document.querySelector('dialog[data-auto-open]');
        if (autoOpen) {
            openDialog(autoOpen);
        }

        syncModalState();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
