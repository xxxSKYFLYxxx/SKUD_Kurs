// Клиентский скрипт системы электронного доступа

document.addEventListener('DOMContentLoaded', () => {
    // 1. Открытие/закрытие бокового меню на узких экранах
    const toggleBtn = document.getElementById('sidebarToggle');
    const sidebar = document.getElementById('sideHeader');
    const backdrop = document.getElementById('sidebarBackdrop');

    const closeSidebar = () => {
        if (sidebar) sidebar.classList.remove('open');
        if (backdrop) backdrop.classList.remove('show');
    };

    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', () => {
            sidebar.classList.toggle('open');
            if (backdrop) backdrop.classList.toggle('show');
        });
    }
    if (backdrop) {
        backdrop.addEventListener('click', closeSidebar);
    }

    // 2. Переключение режима проверки пропуска в симуляторе (для L3-L4)
    const modeRadios = document.querySelectorAll('input[name="check_mode"]');
    const userSelectWrap = document.getElementById('userSelectWrap');
    const cardInputWrap = document.getElementById('cardInputWrap');

    const syncSimulatorMode = () => {
        const checked = document.querySelector('input[name="check_mode"]:checked');
        if (!checked || !userSelectWrap || !cardInputWrap) return;
        if (checked.value === 'card') {
            userSelectWrap.classList.add('d-none');
            cardInputWrap.classList.remove('d-none');
        } else {
            userSelectWrap.classList.remove('d-none');
            cardInputWrap.classList.add('d-none');
        }
    };

    modeRadios.forEach((r) => r.addEventListener('change', syncSimulatorMode));
    syncSimulatorMode();

    // 3. Подтверждение удаления
    document.querySelectorAll('[data-confirm]').forEach((el) => {
        el.addEventListener('click', (event) => {
            const msg = el.getAttribute('data-confirm') || 'Подтвердите действие.';
            if (!window.confirm(msg)) {
                event.preventDefault();
            }
        });
    });
});
