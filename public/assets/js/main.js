document.addEventListener('DOMContentLoaded', () => {
    const authPanel = document.getElementById('headerAuthPanel');
    const openBtns = document.querySelectorAll('.js-open-auth');
    const closeBtn = document.getElementById('closeAuthPanel');
    const tabBtns = document.querySelectorAll('.auth-tab-btn');
    const formLogin = document.getElementById('form-login');
    const formRegister = document.getElementById('form-register');
    const clientAlert = document.querySelector('.js-client-auth-error');

    function switchAuthTab(tabName) {
        if (!authPanel) return;
        tabBtns.forEach(btn => {
            btn.classList.toggle('active', btn.dataset.target === tabName);
        });
        if (formLogin) formLogin.classList.toggle('active', tabName === 'login');
        if (formRegister) formRegister.classList.toggle('active', tabName === 'register');
        if (clientAlert) {
            clientAlert.style.display = 'none';
            clientAlert.textContent = '';
        }
    }

    openBtns.forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            if (!authPanel) return;
            const target = btn.dataset.tab || 'login';
            const alreadyOpenSame = authPanel.classList.contains('is-open') &&
                document.querySelector(`.auth-tab-btn[data-target="${target}"]`)?.classList.contains('active');

            if (alreadyOpenSame) {
                authPanel.classList.remove('is-open');
            } else {
                switchAuthTab(target);
                authPanel.classList.add('is-open');
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        });
    });

    tabBtns.forEach(btn => {
        btn.addEventListener('click', () => switchAuthTab(btn.dataset.target));
    });

    if (closeBtn && authPanel) {
        closeBtn.addEventListener('click', () => authPanel.classList.remove('is-open'));
    }

    document.addEventListener('click', (e) => {
        if (!authPanel || !authPanel.classList.contains('is-open')) return;
        if (!authPanel.contains(e.target) && !e.target.closest('.js-open-auth')) {
            authPanel.classList.remove('is-open');
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && authPanel) {
            authPanel.classList.remove('is-open');
        }
    });

    const emailRegex = /^[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9\-]+(?:\.[a-zA-Z0-9\-]+)*\.[a-zA-Z]{2,}$/;
    const nameRegex = /^[А-Яа-яЁёA-Za-z]+(?:[\s\-][А-Яа-яЁёA-Za-z]+)*$/;

    function setFieldState(input, errorText) {
        if (!input) return true;
        const msgEl = input.parentElement?.querySelector('.field-error-msg');
        if (errorText) {
            input.classList.add('input-invalid');
            input.classList.remove('input-valid');
            if (msgEl) {
                msgEl.textContent = errorText;
                msgEl.classList.add('visible');
            }
            return false;
        }
        input.classList.remove('input-invalid');
        if (input.value.trim() !== '') {
            input.classList.add('input-valid');
        } else {
            input.classList.remove('input-valid');
        }
        if (msgEl) {
            msgEl.textContent = '';
            msgEl.classList.remove('visible');
        }
        return true;
    }

    // Маска ввода телефона: +7 (999) 123-45-67
    const phoneInput = document.getElementById('regPhoneInput');
    function formatPhoneMask(rawValue) {
        let digits = rawValue.replace(/\D/g, '');
        if (!digits) return '';

        if (digits[0] === '8') {
            digits = '7' + digits.slice(1);
        } else if (digits[0] !== '7') {
            digits = '7' + digits;
        }
        digits = digits.slice(0, 11);

        let result = '+7';
        if (digits.length > 1) {
            result += ' (' + digits.slice(1, 4);
        }
        if (digits.length >= 5) {
            result += ') ' + digits.slice(4, 7);
        }
        if (digits.length >= 8) {
            result += '-' + digits.slice(7, 9);
        }
        if (digits.length >= 10) {
            result += '-' + digits.slice(9, 11);
        }
        return result;
    }

    if (phoneInput) {
        if (phoneInput.value) {
            phoneInput.value = formatPhoneMask(phoneInput.value);
        }

        phoneInput.addEventListener('focus', () => {
            if (!phoneInput.value) {
                phoneInput.value = '+7 (';
            }
        });

        phoneInput.addEventListener('blur', () => {
            if (phoneInput.value === '+7 (' || phoneInput.value === '+7') {
                phoneInput.value = '';
                setFieldState(phoneInput, '');
                return;
            }
            const digits = phoneInput.value.replace(/\D/g, '');
            if (digits.length > 0 && digits.length < 11) {
                setFieldState(phoneInput, 'Введите полный номер из 11 цифр');
            } else {
                setFieldState(phoneInput, '');
            }
        });

        phoneInput.addEventListener('keydown', (e) => {
            if (e.key === 'Backspace') {
                const digits = phoneInput.value.replace(/\D/g, '');
                if (digits.length <= 1) {
                    e.preventDefault();
                    phoneInput.value = '';
                    setFieldState(phoneInput, '');
                }
            }
        });

        phoneInput.addEventListener('input', () => {
            phoneInput.value = formatPhoneMask(phoneInput.value);
            const digits = phoneInput.value.replace(/\D/g, '');
            if (digits.length === 11) {
                setFieldState(phoneInput, '');
            }
        });
    }

    // Валидация формы входа
    if (formLogin) {
        const loginEmail = formLogin.querySelector('input[name="email"]');
        const loginPass = formLogin.querySelector('input[name="password"]');

        loginEmail?.addEventListener('blur', () => {
            const val = loginEmail.value.trim();
            if (val && !emailRegex.test(val)) {
                setFieldState(loginEmail, 'Нужен формат почты с @ и доменом (.ru, .com и т.д.)');
            } else {
                setFieldState(loginEmail, '');
            }
        });

        loginEmail?.addEventListener('input', () => {
            if (emailRegex.test(loginEmail.value.trim())) {
                setFieldState(loginEmail, '');
            }
        });

        loginPass?.addEventListener('input', () => {
            if (loginPass.value.length > 0) setFieldState(loginPass, '');
        });

        formLogin.addEventListener('submit', (e) => {
            let ok = true;
            const mailVal = loginEmail.value.trim();
            if (!mailVal) {
                ok = setFieldState(loginEmail, 'Введите электронную почту') && ok;
            } else if (!emailRegex.test(mailVal)) {
                ok = setFieldState(loginEmail, 'Некорректная почта (пример: user@mail.ru)') && ok;
            } else {
                setFieldState(loginEmail, '');
            }

            if (!loginPass.value) {
                ok = setFieldState(loginPass, 'Введите пароль') && ok;
            } else {
                setFieldState(loginPass, '');
            }

            if (!ok) e.preventDefault();
        });
    }

    // Валидация формы регистрации
    if (formRegister) {
        const firstNameInput = formRegister.querySelector('input[name="first_name"]');
        const lastNameInput = formRegister.querySelector('input[name="last_name"]');
        const regEmailInput = formRegister.querySelector('input[name="email"]');
        const passInput = document.getElementById('regPassInput');
        const passConfirmInput = document.getElementById('regPassConfirmInput');

        function validatePersonName(input, label) {
            const val = input.value.trim();
            if (!val) return setFieldState(input, `Укажите ${label}`);
            if (/\d/.test(val)) return setFieldState(input, 'Цифры в имени недопустимы');
            if (val.length < 2 || !nameRegex.test(val)) {
                return setFieldState(input, 'Только буквы, минимум 2 символа');
            }
            return setFieldState(input, '');
        }

        [
            [firstNameInput, 'имя'],
            [lastNameInput, 'фамилию']
        ].forEach(([inp, lbl]) => {
            if (!inp) return;
            inp.addEventListener('input', () => {
                // Сразу убираем случайно нажатые цифры
                const cleaned = inp.value.replace(/[0-9]/g, '');
                if (cleaned !== inp.value) {
                    inp.value = cleaned;
                    setFieldState(inp, 'Цифры не допускаются');
                } else if (inp.value.trim().length >= 2 && nameRegex.test(inp.value.trim())) {
                    setFieldState(inp, '');
                }
            });
            inp.addEventListener('blur', () => {
                if (inp.value.trim() !== '') validatePersonName(inp, lbl);
            });
        });

        regEmailInput?.addEventListener('blur', () => {
            const val = regEmailInput.value.trim();
            if (val && !emailRegex.test(val)) {
                setFieldState(regEmailInput, 'Укажите почту с @ и доменом (.ru, .com и т.д.)');
            } else {
                setFieldState(regEmailInput, '');
            }
        });

        regEmailInput?.addEventListener('input', () => {
            if (emailRegex.test(regEmailInput.value.trim())) {
                setFieldState(regEmailInput, '');
            }
        });

        function checkPasswordMatch() {
            if (!passInput || !passConfirmInput) return true;
            let ok = true;

            if (passInput.value.length > 0 && passInput.value.length < 6) {
                ok = setFieldState(passInput, 'Минимум 6 символов') && ok;
            } else if (passInput.value.length >= 6) {
                setFieldState(passInput, '');
            }

            if (passConfirmInput.value.length > 0) {
                if (passConfirmInput.value !== passInput.value) {
                    ok = setFieldState(passConfirmInput, 'Пароли не совпадают') && ok;
                } else {
                    setFieldState(passConfirmInput, '');
                }
            }
            return ok;
        }

        passInput?.addEventListener('input', checkPasswordMatch);
        passConfirmInput?.addEventListener('input', checkPasswordMatch);

        formRegister.addEventListener('submit', (e) => {
            let valid = true;

            if (!validatePersonName(firstNameInput, 'имя')) valid = false;
            if (!validatePersonName(lastNameInput, 'фамилию')) valid = false;

            const mail = regEmailInput.value.trim();
            if (!mail) {
                valid = setFieldState(regEmailInput, 'Укажите электронную почту') && valid;
            } else if (!emailRegex.test(mail)) {
                valid = setFieldState(regEmailInput, 'Нужен формат user@domain.ru / .com') && valid;
            } else {
                setFieldState(regEmailInput, '');
            }

            const phoneDigits = (phoneInput?.value || '').replace(/\D/g, '');
            if (phoneDigits.length !== 11) {
                valid = setFieldState(phoneInput, 'Введите полный номер +7 (999) 123-45-67') && valid;
            } else {
                setFieldState(phoneInput, '');
            }

            if (!passInput.value || passInput.value.length < 6) {
                valid = setFieldState(passInput, 'Минимум 6 символов') && valid;
            } else {
                setFieldState(passInput, '');
            }

            if (!passConfirmInput.value) {
                valid = setFieldState(passConfirmInput, 'Повторите пароль') && valid;
            } else if (passConfirmInput.value !== passInput.value) {
                valid = setFieldState(passConfirmInput, 'Пароли не совпадают') && valid;
            } else {
                setFieldState(passConfirmInput, '');
            }

            if (!valid) {
                e.preventDefault();
            }
        });
    }

    // Слайдер акционных баннеров на главной
    const promoSlider = document.querySelector('.promo-slider');
    if (promoSlider) {
        const slides = promoSlider.querySelectorAll('.promo-slide');
        const dots = promoSlider.querySelectorAll('.slider-dot');
        const prevBtn = promoSlider.querySelector('.slider-prev');
        const nextBtn = promoSlider.querySelector('.slider-next');
        let currentIndex = 0;
        let timerId = null;

        function showSlide(index) {
            currentIndex = (index + slides.length) % slides.length;
            slides.forEach((sl, idx) => sl.classList.toggle('active', idx === currentIndex));
            dots.forEach((dt, idx) => dt.classList.toggle('active', idx === currentIndex));
        }

        function startAutoSlide() {
            stopAutoSlide();
            timerId = setInterval(() => showSlide(currentIndex + 1), 5500);
        }

        function stopAutoSlide() {
            if (timerId) {
                clearInterval(timerId);
                timerId = null;
            }
        }

        if (prevBtn) {
            prevBtn.addEventListener('click', () => {
                showSlide(currentIndex - 1);
                startAutoSlide();
            });
        }

        if (nextBtn) {
            nextBtn.addEventListener('click', () => {
                showSlide(currentIndex + 1);
                startAutoSlide();
            });
        }

        dots.forEach(dot => {
            dot.addEventListener('click', () => {
                showSlide(Number(dot.dataset.slide || 0));
                startAutoSlide();
            });
        });

        promoSlider.addEventListener('mouseenter', stopAutoSlide);
        promoSlider.addEventListener('mouseleave', startAutoSlide);

        startAutoSlide();
    }

    // Переключатель режима каталога (Таблица / Плитка)
    const catalogContainer = document.getElementById('catalogContainer');
    const viewBtns = document.querySelectorAll('.view-mode-btn');
    if (catalogContainer && viewBtns.length > 0) {
        const savedView = localStorage.getItem('technomir_catalog_view') || 'table';

        function applyCatalogView(mode) {
            catalogContainer.classList.toggle('catalog-view-table', mode === 'table');
            catalogContainer.classList.toggle('catalog-view-grid', mode === 'grid');
            viewBtns.forEach(b => b.classList.toggle('active', b.dataset.view === mode));
        }

        applyCatalogView(savedView === 'grid' ? 'grid' : 'table');

        viewBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                const mode = btn.dataset.view || 'table';
                localStorage.setItem('technomir_catalog_view', mode);
                applyCatalogView(mode);
            });
        });
    }

    // Карусель изображений и увеличение на странице товара
    const productCarousel = document.getElementById('productCarousel');
    const lightbox = document.getElementById('imageLightbox');
    const lightboxImg = document.getElementById('lightboxImg');
    const closeLightbox = document.getElementById('closeLightbox');

    if (productCarousel) {
        const mainImgs = productCarousel.querySelectorAll('.gallery-main-img');
        const thumbBtns = productCarousel.querySelectorAll('.gallery-thumb-btn');
        const prevBtn = productCarousel.querySelector('.gallery-prev');
        const nextBtn = productCarousel.querySelector('.gallery-next');
        let activeIdx = 0;

        function setGallerySlide(idx) {
            if (mainImgs.length === 0) return;
            activeIdx = (idx + mainImgs.length) % mainImgs.length;
            mainImgs.forEach((img, i) => img.classList.toggle('active', i === activeIdx));
            thumbBtns.forEach((th, i) => th.classList.toggle('active', i === activeIdx));
        }

        prevBtn?.addEventListener('click', () => setGallerySlide(activeIdx - 1));
        nextBtn?.addEventListener('click', () => setGallerySlide(activeIdx + 1));

        thumbBtns.forEach(th => {
            th.addEventListener('click', () => setGallerySlide(Number(th.dataset.index || 0)));
        });

        mainImgs.forEach(img => {
            img.addEventListener('click', () => {
                if (!lightbox || !lightboxImg) return;
                lightboxImg.src = img.src;
                lightbox.classList.add('open');
            });
        });
    }

    if (lightbox) {
        closeLightbox?.addEventListener('click', () => lightbox.classList.remove('open'));
        lightbox.addEventListener('click', (e) => {
            if (e.target === lightbox) lightbox.classList.remove('open');
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') lightbox.classList.remove('open');
        });
    }

    // Динамические строки характеристик в админ-панели
    const addSpecBtn = document.getElementById('addSpecRowBtn');
    const specsContainer = document.getElementById('specsRowsContainer');

    if (addSpecBtn && specsContainer) {
        addSpecBtn.addEventListener('click', () => {
            const row = document.createElement('div');
            row.className = 'spec-edit-row';
            row.innerHTML = `
                <input type="text" name="spec_name[]" placeholder="Название характеристики">
                <input type="text" name="spec_value[]" placeholder="Значение">
                <button type="button" class="btn btn-outline btn-sm js-remove-spec" title="Убрать строку">&times;</button>
            `;
            specsContainer.appendChild(row);
        });

        specsContainer.addEventListener('click', (e) => {
            const removeBtn = e.target.closest('.js-remove-spec');
            if (!removeBtn) return;
            const rows = specsContainer.querySelectorAll('.spec-edit-row');
            const targetRow = removeBtn.closest('.spec-edit-row');
            if (rows.length > 1) {
                targetRow?.remove();
            } else if (targetRow) {
                targetRow.querySelectorAll('input').forEach(inp => { inp.value = ''; });
            }
        });
    }
});
