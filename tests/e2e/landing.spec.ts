import { expect, test } from '@playwright/test';
import { latestEmailTo, linkIn } from './support/mailpit';
import { PASSWORD, uniqueEmail } from './support/users';

test('a visitor searches from the home page and finds it again', async ({
    page,
}) => {
    await page.goto('/');
    await page.locator('#hero-search').fill('Laravel');
    await page.getByRole('button', { name: 'Buscar ofertas' }).click();

    await expect(page).toHaveURL(/\/jobs\?q=Laravel/);
    await expect(
        page.getByRole('button', { name: 'Laravel', exact: true }),
    ).toBeVisible();

    await page.getByRole('button', { name: 'Quitar «Laravel»' }).click();
    await page.reload();
    await expect(page.getByRole('searchbox')).toHaveValue('Laravel');
});

test('the job counter shows its total at once with reduced motion', async ({
    page,
}) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.goto('/');

    await expect(page.getByText(/(de|sumadas de) \d+ fuentes?$/)).toBeVisible();
});

test('a search chosen before signing up becomes an alert after verifying', async ({
    page,
}) => {
    const email = uniqueEmail('guest-search');

    await page.goto('/jobs?q=Laravel');
    await page
        .getByRole('button', { name: 'Crear cuenta y guardar búsqueda' })
        .click();
    await page.getByLabel('Nombre').fill('Gema Guarda');
    await page.getByLabel('Correo electrónico').fill(email);
    await page.getByLabel('Contraseña', { exact: true }).fill(PASSWORD);
    await page.getByLabel('Confirmar contraseña').fill(PASSWORD);
    await page.getByRole('button', { name: 'Crear cuenta' }).click();
    await expect(
        page.getByText('Verifica tu correo para guardar tu búsqueda.'),
    ).toBeVisible();

    const html = await latestEmailTo(email);
    await page.goto(linkIn(html, '/email/verify/'));

    const dialog = page.getByRole('dialog', {
        name: 'Crear alerta con esta búsqueda',
    });
    await expect(dialog.getByLabel('Nombre')).toHaveValue('Laravel');
    // Consent is never ticked on the visitor's behalf.
    const consent = dialog.getByRole('checkbox', { name: /Acepto recibir/ });
    await expect(consent).not.toBeChecked();
    await consent.click();
    await dialog.getByRole('button', { name: 'Guardar alerta' }).click();

    await expect(dialog).toBeHidden();
    await page.goto('/alerts');
    await expect(page.getByText('Laravel').first()).toBeVisible();
});
