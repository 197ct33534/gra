import { randomInt } from 'node:crypto';
import { expect, test } from '@playwright/test';

test.use({
    viewport: { width: 360, height: 800 },
    isMobile: true,
    hasTouch: true,
    locale: 'vi-VN',
    timezoneId: 'Asia/Ho_Chi_Minh',
});

test('khách đặt lịch, cố vấn check-in và tạo lệnh sửa chữa', async ({ page }) => {
    test.setTimeout(60_000);
    const configured = process.env.BASE_URL ?? 'http://127.0.0.1:8142';
    if (new URL(configured).origin !== 'http://127.0.0.1:8142') {
        throw new Error('Ca ghi dữ liệu này chỉ chạy trên demo QA cổng 8142.');
    }

    const [day, month, year] = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Asia/Ho_Chi_Minh',
    }).format(new Date(Date.now() + 86_400_000)).split('/');

    await test.step('Khách nhận mã lịch từ website', async () => {
        await page.goto(configured + '/dat-lich');
        await page.locator('#f-name').fill('Khách Mobile QA');
        await page.locator('#f-phone').fill('0933222111');
        await page.locator('#f-plate').fill('51Z' + randomInt(10000, 99999));
        await page.locator('#f-time').fill(day + month + year);
        await page.locator('input[type=time]').fill('14:15');
        await page.locator('.choice').first().tap();
        await page.locator('#booking-form button[type=submit]').tap();
        await expect(page.locator('#booking-code')).toHaveText(/^LH-/);
    });

    const code = (await page.locator('#booking-code').innerText()).trim();
    await test.step('Cố vấn dùng mã lịch để tiếp nhận xe', async () => {
        await page.goto(configured + '/admin/login');
        const email = page.locator('input[type=email]');
        await expect(email).toBeFocused();
        await email.fill('sa1@gara.vn');
        await page.locator('input[type=password]').fill('password');
        await page.locator('button[type=submit]').tap();
        await expect(page).toHaveURL(configured + '/admin');
        await page.goto(configured + '/admin/appointments');
        await page.getByRole('searchbox', { name: 'Tìm kiếm', exact: true }).fill(code);
        const row = page.getByRole('row').filter({ hasText: code });
        await row.locator('a[href*="/appointments/"]:visible').first().tap();
        await expect(page.getByText('Website · Bảo dưỡng định kỳ')).toBeVisible();
        const appointmentUrl = page.url();

        await page.getByRole('button', { name: 'Xe đã tới' }).tap();
        const dialog = page.getByRole('dialog');
        await dialog.getByRole('spinbutton', { name: /ODO/ }).fill('42000');
        await dialog.getByRole('button', { name: /Xác nhận|Gửi|Lưu|Xe đã tới/ }).first().tap();
        await expect(page).toHaveURL(/\/admin\/work-orders\/\d+\/edit/);
        const heading = page.getByRole('heading', { level: 1 });
        await expect(heading).toContainText('RO-');
        await expect(page.getByText('Vui lòng chọn một tùy chọn.', { exact: true }).first()).toBeAttached();
        await expect(page.getByText(/^Select an option\.?$/)).toHaveCount(0);
        const orderUrl = new URL(page.url()).pathname.replace(/\/edit$/, '');
        const order = (await heading.innerText()).match(/RO-[\w-]+/)?.[0] ?? '';
        await page.goto(appointmentUrl);
        await expect(page.getByRole('button', { name: 'Xe đã tới' })).toHaveCount(0);
        const orderLink = page.getByRole('link', { name: order, exact: true });
        await expect(orderLink).toBeVisible();
        await orderLink.tap();
        await expect(page).toHaveURL(configured + orderUrl);
        await expect(page.getByRole('heading', { level: 1 })).toContainText(order);
    });
});
