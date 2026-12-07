/* Solo One-Product Theme 1.1.0 - https://webocreation.com/opencart-one-product-theme/ */
(function () {
    'use strict';

    var config = window.solotheme || {};
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var going = document.querySelector('[data-solo-going]');

    function toCheckout(url) {
        if (going) {
            going.classList.add('is-shown');
        }

        window.location = url || config.checkout;
    }

    // Buy now everywhere: the product page and any other add-to-cart form that does not follow json.redirect itself.
    if (window.jQuery && config.buyNow) {
        jQuery(document).ajaxSuccess(function (event, xhr, settings) {
            // OpenCart 4: checkout/cart.add, OpenCart 3: checkout/cart/add
            if (!settings.url || !/checkout\/cart[.\/]add/.test(settings.url)) {
                return;
            }

            var json = xhr.responseJSON;

            if (json && json.success && !json.error && json.redirect) {
                toCheckout(json.redirect);
            }
        });
    }

    var landing = document.getElementById('solo');

    if (!landing) {
        return;
    }

    // ---------- Add to cart from the landing page ----------
    var form = document.getElementById('solo-form');

    if (form) {
        var alertBox = form.querySelector('.solo-form-alert');
        var qty = form.querySelector('input[name="quantity"]');

        form.addEventListener('click', function (e) {
            var step = e.target.closest('[data-solo-step]');

            if (step && qty) {
                var min = parseInt(qty.min, 10) || 1;

                qty.value = Math.max(min, (parseInt(qty.value, 10) || min) + parseInt(step.getAttribute('data-solo-step'), 10));
            }
        });

        form.addEventListener('submit', function (e) {
            e.preventDefault();

            var buttons = document.querySelectorAll('[data-solo-buy]');

            buttons.forEach(function (button) {
                button.classList.add('is-loading');
                button.disabled = true;
            });

            form.querySelectorAll('.is-invalid').forEach(function (el) {
                el.classList.remove('is-invalid');
            });

            form.querySelectorAll('.invalid-feedback').forEach(function (el) {
                el.classList.remove('d-block');
                el.textContent = '';
            });

            alertBox.textContent = '';

            fetch(form.action.replace(/&amp;/g, '&'), {
                method: 'POST',
                body: new URLSearchParams(new FormData(form)),
                headers: {'X-Requested-With': 'XMLHttpRequest'},
                credentials: 'same-origin'
            }).then(function (response) {
                return response.json();
            }).then(function (json) {
                if (json.error) {
                    var first = null;

                    // OpenCart 3 nests option errors: {option: {12: '...'}}. Flatten them to option_12.
                    if (json.error.option && typeof json.error.option === 'object') {
                        Object.keys(json.error.option).forEach(function (id) {
                            json.error['option_' + id] = json.error.option[id];
                        });

                        delete json.error.option;
                    }

                    Object.keys(json.error).forEach(function (key) {
                        var feedback = document.getElementById('error-' + key.replace(/_/g, '-'));

                        if (feedback) {
                            feedback.innerHTML = json.error[key];
                            feedback.classList.add('d-block');
                            first = first || feedback;

                            var field = feedback.parentNode.querySelector('.form-control, .form-select');

                            if (field) {
                                field.classList.add('is-invalid');
                            }
                        } else {
                            alertBox.innerHTML = json.error[key];
                        }
                    });

                    if (first) {
                        first.parentNode.scrollIntoView({behavior: reduce ? 'auto' : 'smooth', block: 'center'});
                    }

                    throw 'error';
                }

                if (json.success) {
                    var cart = document.getElementById('cart');

                    if (config.buyNow) {
                        toCheckout(json.redirect);

                        return;
                    }

                    alertBox.className = 'solo-form-alert solo-form-ok';
                    alertBox.innerHTML = json.success;

                    if (cart && window.jQuery) {
                        if (config.cartInfo) {
                            jQuery('#cart > ul').load(config.cartInfo + ' ul li');
                        } else {
                            jQuery(cart).load('index.php?route=common/cart.info&language=' + encodeURIComponent(config.language || ''));
                        }
                    }
                }
            }).catch(function () {}).finally(function () {
                if (!going || !going.classList.contains('is-shown')) {
                    buttons.forEach(function (button) {
                        button.classList.remove('is-loading');
                        button.disabled = false;
                    });
                }
            });
        });
    }

    // ---------- 3D stage: follows the pointer, sways when idle ----------
    var stage = landing.querySelector('[data-solo-stage]');
    var spin = landing.querySelector('[data-solo-spin]');

    if (stage && !reduce) {
        var target = {x: 0, y: 0};
        var current = {x: 0, y: 0};
        var pointer = false;
        var angle = 0;
        var velocity = 0.18;
        var dragging = false;
        var lastX = 0;
        var t0 = performance.now();

        window.addEventListener('pointermove', function (e) {
            var rect = stage.getBoundingClientRect();

            target.y = ((e.clientX - (rect.left + rect.width / 2)) / window.innerWidth) * 36;
            target.x = -((e.clientY - (rect.top + rect.height / 2)) / window.innerHeight) * 22;
            pointer = true;

            stage.style.setProperty('--gx', ((e.clientX - rect.left) / rect.width * 100) + '%');
            stage.style.setProperty('--gy', ((e.clientY - rect.top) / rect.height * 100) + '%');

            if (dragging) {
                velocity = (e.clientX - lastX) * 0.35;
                angle += velocity;
                lastX = e.clientX;
            }
        }, {passive: true});

        document.addEventListener('mouseleave', function () {
            pointer = false;
        });

        if (spin) {
            spin.addEventListener('pointerdown', function (e) {
                dragging = true;
                lastX = e.clientX;
            });

            window.addEventListener('pointerup', function () {
                dragging = false;
            });
        }

        (function frame(now) {
            var t = (now - t0) / 1000;

            if (!pointer) {
                target.x = Math.sin(t * 0.7) * 6;
                target.y = Math.sin(t * 0.45) * 14;
            }

            current.x += (target.x - current.x) * 0.08;
            current.y += (target.y - current.y) * 0.08;

            stage.style.setProperty('--rx', current.x.toFixed(2) + 'deg');
            stage.style.setProperty('--ry', current.y.toFixed(2) + 'deg');

            if (spin) {
                if (!dragging) {
                    // ease back to a slow constant spin after a drag
                    velocity += (0.18 - velocity) * 0.03;
                    angle += velocity;
                }

                spin.style.setProperty('--spin', angle.toFixed(2) + 'deg');
            }

            requestAnimationFrame(frame);
        })(t0);
    }

    // ---------- Cards tilt under the pointer ----------
    if (!reduce && window.matchMedia('(hover: hover)').matches) {
        landing.querySelectorAll('[data-solo-tiltcard]').forEach(function (card) {
            card.addEventListener('pointermove', function (e) {
                var rect = card.getBoundingClientRect();
                var x = (e.clientX - rect.left) / rect.width - 0.5;
                var y = (e.clientY - rect.top) / rect.height - 0.5;

                card.style.transform = 'perspective(800px) rotateX(' + (-y * 12).toFixed(2) + 'deg) rotateY(' + (x * 14).toFixed(2) + 'deg) translateZ(10px)';
            });

            card.addEventListener('pointerleave', function () {
                card.style.transform = '';
            });
        });
    }

    // ---------- Reveal on scroll ----------
    var reveal = landing.querySelectorAll('[data-solo-reveal]');

    if ('IntersectionObserver' in window && !reduce) {
        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-in');
                    observer.unobserve(entry.target);
                }
            });
        }, {threshold: 0.15, rootMargin: '0px 0px -40px 0px'});

        reveal.forEach(function (el) {
            observer.observe(el);
        });
    } else {
        reveal.forEach(function (el) {
            el.classList.add('is-in');
        });
    }

    // ---------- The details: a book that turns a page as you scroll ----------
    // The server prints the pages in a row; here they are bound into leaves (two pages per leaf, one on phones)
    // inside a pinned stage. Scrolling through the stage turns the leaves one after another.
    var flip = landing.querySelector('[data-solo-flip]');

    // The server splits the text by length; a wider fallback font could still overflow a page, so shrink that page's type.
    var fitPages = function () {
        flip.querySelectorAll('.solo-page-text').forEach(function (page) {
            var body = page.querySelector('.solo-page-body');
            var style = getComputedStyle(page);
            var room = page.clientHeight - parseFloat(style.paddingTop) - parseFloat(style.paddingBottom);
            var scale = 1;

            page.style.fontSize = '';

            while (body.scrollHeight > room && scale > 0.7) {
                scale -= 0.05;
                page.style.fontSize = 'calc(var(--pw) * ' + (0.042 * scale).toFixed(4) + ')';
            }
        });
    };

    if (flip && reduce) {
        // no turning pages: the row is swiped instead, so the "scroll to turn" hint goes
        landing.querySelector('.solo-flip-hint').hidden = true;

        fitPages();
    }

    if (flip && !reduce) {
        var source = flip.querySelector('.solo-flip-pages');
        var pages = Array.prototype.slice.call(source.children);
        var track = document.createElement('div');
        var header = document.querySelector('header');

        track.className = 'solo-flip-track';
        track.innerHTML = '<div class="solo-flip-sticky"><div class="solo-flipbook"></div><div class="solo-flip-nav">'
            + '<button type="button" data-dir="-1"><i class="fa-solid fa-chevron-left"></i></button>'
            + '<span class="solo-flip-count" aria-live="polite"></span>'
            + '<button type="button" data-dir="1"><i class="fa-solid fa-chevron-right"></i></button></div></div>';

        var sticky = track.firstChild;
        var book = sticky.querySelector('.solo-flipbook');
        var count = sticky.querySelector('.solo-flip-count');
        var prev = sticky.querySelector('[data-dir="-1"]');
        var next = sticky.querySelector('[data-dir="1"]');
        var phone = window.matchMedia('(max-width: 767.98px)');
        var leaves = [];
        var single = null;
        var flips = 0;
        var at = 0;
        var queued = false;

        prev.setAttribute('aria-label', flip.getAttribute('data-prev'));
        next.setAttribute('aria-label', flip.getAttribute('data-next'));

        flip.appendChild(track);
        flip.classList.add('is-ready');

        var headerHeight = function () {
            var height = header && getComputedStyle(header).position === 'sticky' ? header.offsetHeight : 0;

            landing.style.setProperty('--solo-header-h', height + 'px');

            return height;
        };

        var build = function () {
            if (phone.matches === single) {
                return;
            }

            single = phone.matches;

            pages.forEach(function (page) {
                source.appendChild(page);
            });

            book.innerHTML = '';
            leaves = [];

            // a phone shows one page at a time, so the blank page that evens out a spread is left out
            var list = single ? pages.filter(function (page) {
                return !page.classList.contains('solo-page-blank');
            }) : pages;

            for (var i = 0; i < list.length; i += single ? 1 : 2) {
                var leaf = document.createElement('div');
                var front = document.createElement('div');
                var back = document.createElement('div');

                leaf.className = 'solo-leaf';
                front.className = 'solo-leaf-face solo-leaf-front';
                back.className = 'solo-leaf-face solo-leaf-back';

                front.appendChild(list[i]);

                if (!single && list[i + 1]) {
                    back.appendChild(list[i + 1]);
                }

                leaf.appendChild(front);
                leaf.appendChild(back);
                book.appendChild(leaf);
                leaves.push(leaf);
            }

            // the last leaf stays put: its front is the last page
            flips = Math.max(1, leaves.length - 1);

            book.classList.toggle('is-single', single);
            track.style.setProperty('--flips', flips);

            fitPages();
        };

        var span = function () {
            return Math.max(1, track.offsetHeight - sticky.offsetHeight);
        };

        var render = function () {
            queued = false;

            var progress = Math.min(1, Math.max(0, (headerH - track.getBoundingClientRect().top) / span()));
            var turned = progress * flips;

            leaves.forEach(function (leaf, i) {
                // each spread holds still for a moment before the next leaf lifts, so it can be read
                var t = Math.min(1, Math.max(0, (turned - i - 0.175) / 0.65));

                t = t * t * (3 - 2 * t);

                leaf.style.setProperty('--a', (-180 * t).toFixed(2) + 'deg');
                leaf.style.setProperty('--shade', Math.sin(t * Math.PI).toFixed(3));
                // pages still to turn lie on the right, the first on top; turned pages pile up on the left
                leaf.style.zIndex = t > 0.5 ? i + 1 : leaves.length * 2 - i;
            });

            // closed, the book sits in the middle of the stage; it slides over as the cover opens
            book.style.setProperty('--shift', single ? '0px' : (-(1 - Math.min(1, turned)) * book.offsetWidth / 4).toFixed(1) + 'px');

            at = Math.round(turned);
            count.textContent = (at + 1) + ' / ' + (flips + 1);
            prev.disabled = at <= 0;
            next.disabled = at >= flips;
        };

        var queue = function () {
            if (!queued) {
                queued = true;
                requestAnimationFrame(render);
            }
        };

        sticky.querySelector('.solo-flip-nav').addEventListener('click', function (e) {
            var button = e.target.closest('[data-dir]');

            if (!button) {
                return;
            }

            var to = Math.min(flips, Math.max(0, at + parseInt(button.getAttribute('data-dir'), 10)));
            var top = track.getBoundingClientRect().top + window.pageYOffset - headerH;

            window.scrollTo({top: top + span() * to / flips + 1, behavior: 'smooth'});
        });

        var headerH = headerHeight();

        build();
        render();

        window.addEventListener('scroll', queue, {passive: true});
        window.addEventListener('resize', function () {
            headerH = headerHeight();
            build();
            queue();
        });
    }

    // ---------- Sticky buy bar: shown once the hero buy button scrolls away ----------
    var bar = landing.querySelector('[data-solo-bar]');
    var heroBuy = form ? form.querySelector('.solo-buy-row') : null;
    var cta = landing.querySelector('.solo-cta');

    if (bar && heroBuy && 'IntersectionObserver' in window) {
        var heroVisible = true;
        var ctaVisible = false;

        var update = function () {
            bar.classList.toggle('is-shown', !heroVisible && !ctaVisible);
        };

        new IntersectionObserver(function (entries) {
            heroVisible = entries[0].isIntersecting || entries[0].boundingClientRect.top > 0;
            update();
        }).observe(heroBuy);

        if (cta) {
            new IntersectionObserver(function (entries) {
                ctaVisible = entries[0].isIntersecting;
                update();
            }).observe(cta);
        }
    }

    // ---------- Countdown ----------
    var countdown = landing.querySelector('[data-solo-countdown]');

    if (countdown) {
        var end = new Date(countdown.getAttribute('data-solo-countdown')).getTime();
        var units = {};

        countdown.querySelectorAll('[data-unit]').forEach(function (el) {
            units[el.getAttribute('data-unit')] = el;
        });

        var tick = function () {
            var left = Math.max(0, Math.floor((end - Date.now()) / 1000));
            var values = {
                d: String(Math.floor(left / 86400)),
                h: String(Math.floor(left % 86400 / 3600)).padStart(2, '0'),
                m: String(Math.floor(left % 3600 / 60)).padStart(2, '0'),
                s: String(left % 60).padStart(2, '0')
            };

            Object.keys(values).forEach(function (key) {
                if (units[key] && units[key].textContent !== values[key]) {
                    units[key].textContent = values[key];
                    units[key].classList.remove('flip');
                    void units[key].offsetWidth;
                    units[key].classList.add('flip');
                }
            });

            if (!left) {
                clearInterval(timer);
            }
        };

        var timer = setInterval(tick, 1000);

        tick();
    }

    // ---------- Lightbox ----------
    landing.addEventListener('click', function (e) {
        var link = e.target.closest('[data-solo-lightbox]');

        if (!link) {
            return;
        }

        e.preventDefault();

        var box = document.createElement('div');

        box.className = 'solo-lightbox';
        box.innerHTML = '<img alt="">';
        box.firstChild.src = link.href;
        box.firstChild.alt = (link.querySelector('img') || {}).alt || '';

        var close = function () {
            box.remove();
            document.removeEventListener('keydown', onKey);
        };

        var onKey = function (ev) {
            if (ev.key === 'Escape') {
                close();
            }
        };

        box.addEventListener('click', close);
        document.addEventListener('keydown', onKey);
        document.body.appendChild(box);
    });
})();
