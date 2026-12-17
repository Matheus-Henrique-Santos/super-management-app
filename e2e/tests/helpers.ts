import { expect, type Locator, type Page } from '@playwright/test';

export const DEV_LOGIN = { username: 'Matheus', password: '123' };

/**
 * Full-page screenshot: e2e/screenshots or, with `dev.sh validate`, the local report
 * (SHOTS_DIR = validacao/<data>/screenshots). With REVIEW_DIR (CI), also a small JPEG
 * copy, printed into the job log for review.
 */
export async function shot(page: Page, name: string): Promise<void> {
    await page.screenshot({ path: `${process.env.SHOTS_DIR ?? 'screenshots'}/${name}.png`, fullPage: true });
    if (process.env.REVIEW_DIR) {
        await page.screenshot({ path: `${process.env.REVIEW_DIR}/${name}.jpg`, fullPage: true, type: 'jpeg', quality: 45 });
    }
}

export async function signIn(page: Page, login = DEV_LOGIN.username, password = DEV_LOGIN.password): Promise<void> {
    await page.goto('/entrar');
    await page.getByLabel('E-mail ou usuário').fill(login);
    await page.getByLabel('Senha').fill(password);
    await page.getByRole('button', { name: 'ENTRAR' }).click();
    await expect(page).toHaveURL(/\/painel$/);
}

/** Picks the first option whose text contains `text` (option labels carry CNPJ, unit etc.). */
export async function selectByText(select: Locator, text: string): Promise<void> {
    const option = select.locator('option', { hasText: text }).first();
    await expect(option).toBeAttached();
    const value = await option.getAttribute('value');
    await select.selectOption(value ?? '');
}

/** A valid CNPJ (check digits computed) from 8 root digits, branch 0001. */
export function cnpj(root: string): string {
    const base = (root + '0001').split('').map(Number);
    const digit = (numbers: number[]): number => {
        const weights = numbers.length === 12 ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2] : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        const sum = numbers.reduce((total, n, i) => total + n * weights[i], 0);
        const rest = sum % 11;
        return rest < 2 ? 0 : 11 - rest;
    };
    const first = digit(base);
    const second = digit([...base, first]);
    return [...base, first, second].join('');
}
