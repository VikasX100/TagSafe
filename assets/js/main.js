(function () {
    'use strict';

    document.documentElement.classList.add('js-ready');

    function injectGlobalVideoBackground() {
        if (!document.body || document.querySelector('.global-video-bg')) {
            return;
        }

        if (document.body.hasAttribute('data-disable-video-bg')) {
            return;
        }

        var path = window.location.pathname || '/';
        var parts = path.split('/').filter(Boolean);
        var base = parts.length > 0 ? '/' + parts[0] + '/' : '/';
        var fileName = 'From Main Klickpin CF- Pinterest Video - 5DjEg7wPw.mp4';
        var videoUrl = base + encodeURIComponent(fileName);

        var bg = document.createElement('div');
        bg.className = 'global-video-bg';

        var video = document.createElement('video');
        video.autoplay = true;
        video.muted = true;
        video.loop = true;
        video.playsInline = true;
        video.preload = 'auto';
        video.setAttribute('aria-hidden', 'true');
        video.src = videoUrl;

        var overlay = document.createElement('div');
        overlay.className = 'global-video-overlay';

        video.addEventListener('loadeddata', function () {
            document.body.classList.add('video-bg-active');
        });

        video.addEventListener('error', function () {
            document.body.classList.add('video-bg-fallback');
        });

        bg.appendChild(video);
        document.body.insertBefore(bg, document.body.firstChild);
        document.body.insertBefore(overlay, bg.nextSibling);

        var playPromise = video.play();
        if (playPromise && typeof playPromise.catch === 'function') {
            playPromise.catch(function () {
                document.body.classList.add('video-bg-fallback');
            });
        }
    }

    function autoDismissAlerts() {
        var alerts = document.querySelectorAll('.ok, .alert-ok');
        alerts.forEach(function (el) {
            setTimeout(function () {
                el.style.transition = 'opacity 0.25s ease';
                el.style.opacity = '0';
                setTimeout(function () {
                    if (el.parentNode) {
                        el.parentNode.removeChild(el);
                    }
                }, 280);
            }, 4200);
        });
    }

    function markLoadingButtons() {
        var forms = document.querySelectorAll('form');
        forms.forEach(function (form) {
            form.addEventListener('submit', function () {
                var submitBtn = form.querySelector('button[type="submit"]');
                if (!submitBtn || submitBtn.dataset.keepText === '1') {
                    return;
                }

                submitBtn.dataset.originalText = submitBtn.textContent;
                submitBtn.textContent = 'Processing...';
                submitBtn.disabled = true;
            });
        });
    }

    function confirmDestructive() {
        var toggleForms = document.querySelectorAll('form[action*="toggle_qr.php"]');
        toggleForms.forEach(function (form) {
            form.addEventListener('submit', function (ev) {
                var target = form.querySelector('input[name="target_state"]');
                if (!target || target.value !== '0') {
                    return;
                }

                var ok = window.confirm('Disable this QR code? Scanners will not be able to contact you.');
                if (!ok) {
                    ev.preventDefault();
                }
            });
        });
    }

    function bindMobileNav() {
        var toggles = document.querySelectorAll('[data-nav-toggle]');
        toggles.forEach(function (toggle) {
            var targetId = toggle.getAttribute('data-nav-toggle');
            if (!targetId) {
                return;
            }

            var panel = document.getElementById(targetId);
            if (!panel) {
                return;
            }

            toggle.addEventListener('click', function () {
                panel.classList.toggle('open');
            });

            panel.querySelectorAll('a').forEach(function (link) {
                link.addEventListener('click', function () {
                    panel.classList.remove('open');
                });
            });
        });
    }

    function revealOnScroll() {
        var items = document.querySelectorAll('.ts-reveal');
        if (!items.length || typeof IntersectionObserver === 'undefined') {
            items.forEach(function (item) {
                item.classList.add('in');
            });
            return;
        }

        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (!entry.isIntersecting) {
                    return;
                }

                entry.target.classList.add('in');
                observer.unobserve(entry.target);
            });
        }, {
            threshold: 0.15
        });

        items.forEach(function (item) {
            observer.observe(item);
        });
    }

    injectGlobalVideoBackground();
    autoDismissAlerts();
    markLoadingButtons();
    confirmDestructive();
    bindMobileNav();
    revealOnScroll();
})();
