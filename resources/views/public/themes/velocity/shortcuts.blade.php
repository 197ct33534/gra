{{-- Gợi ý giờ mong muốn. Mọi lựa chọn vẫn đi qua cặp ngày/giờ và syncTime của form chung. --}}
{
    const formGrid = start.closest('.form-grid');
    const services = formGrid.querySelector('#f-service');
    formGrid.prepend(services, start.closest('.field'), formGrid.querySelector('#f-plate').closest('.field'));
    start.closest('.field').classList.add('v-schedule');

    // Nếu đã chọn dịch vụ từ trang chủ, thu gọn danh sách nhưng giữ nguyên radio gửi lên.
    const selected = services.querySelector('input:checked');
    if (selected?.value && !services.classList.contains('has-error')) {
        const change = document.createElement('button');
        change.type = 'button';
        change.className = 'v-change';
        change.textContent = 'Đổi dịch vụ';
        services.querySelector('legend').append(change);
        services.classList.add('v-compact');
        change.addEventListener('click', () => {
            services.classList.remove('v-compact');
            change.remove();
            selected.focus();
        });
    }

    const shortcuts = document.createElement('div');
    shortcuts.className = 'v-shortcuts';
    pair.before(shortcuts);

    function addRow(label, field, choices) {
        const group = document.createElement('div');
        group.setAttribute('role', 'group');
        group.setAttribute('aria-label', label);
        const heading = document.createElement('b');
        heading.textContent = label;
        shortcuts.append(heading, group);
        for (const value of choices) {
            const button = document.createElement('button');
            button.type = 'button';
            button.value = value;
            button.textContent = value.slice(0, 5);
            button.setAttribute('aria-label', value);
            button.addEventListener('click', () => {
                field.value = value;
                field.dispatchEvent(new Event('input', {bubbles: true}));
            });
            group.append(button);
        }
        const refresh = () => {
            for (const button of group.children) {
                button.setAttribute('aria-pressed', String(field.value === button.value));
            }
        };
        field.addEventListener('input', refresh);
        field.addEventListener('change', refresh);
        refresh();
    }

    const day = new Date(garageDay.format(new Date()) + 'T00:00:00Z');
    const days = [];
    const closedDays = @js($site['closed_weekdays'] ?? []);
    for (let i = 0; i < 35 && days.length < 5; i++) {
        day.setUTCDate(day.getUTCDate() + 1);
        if (closedDays.includes(day.getUTCDay())) continue;
        days.push(day.toISOString().slice(0, 10).split('-').reverse().join('/'));
    }
    if (days.length) addRow('Ngày mang xe đến', date, days);
    addRow('Giờ hẹn gợi ý', time, ['08:00', '09:30', '13:00', '15:30'].filter(
        slot => [...time.options].some(option => option.value === slot)
    ));
}
