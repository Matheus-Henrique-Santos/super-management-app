import AxeBuilder from '@axe-core/playwright';
import { expect, type Locator, type Page } from '@playwright/test';

/** Set by `dev.sh validate video` (see playwright.config.ts). */
const RECORDING = process.env.VALIDATE_VIDEO === '1';

/** Name of the flow's video, in Portuguese (validate.mjs: videos/01-paginas-publicas-e-login.webm). */
export function video(name: string): { annotation: { type: string; description: string } } {
    return { annotation: { type: 'video', description: name } };
}

export const DEV_LOGIN = { username: 'Matheus', password: '123' };

/**
 * Full-page screenshot: e2e/screenshots or, with `dev.sh validate`, the local report
 * (SHOTS_DIR = validacao/<data>/screenshots). With REVIEW_DIR (CI), also a small JPEG
 * copy, printed into the job log for review.
 *
 * Every screen captured is also checked for accessibility, in the state it is in (errors
 * on display included).
 */
export async function shot(page: Page, name: string): Promise<void> {
    // A full-page capture and the audit would make the video jump: the screen only holds still.
    if (RECORDING) return page.waitForTimeout(1_500);
    await page.screenshot({ path: `${process.env.SHOTS_DIR ?? 'screenshots'}/${name}.png`, fullPage: true });
    if (process.env.REVIEW_DIR) {
        await page.screenshot({ path: `${process.env.REVIEW_DIR}/${name}.jpg`, fullPage: true, type: 'jpeg', quality: 45 });
    }
    await auditAccessibility(page, name);
}

/** WCAG problems of the screens captured so far, in the order they were found. */
const accessibilityProblems: string[] = [];

/**
 * WCAG 2.1 A/AA violations that axe-core can detect: contrast, labels, landmarks, ARIA.
 * Only collected here: the flows depend on each other, so failing on the first screen
 * would hide the problems of all the next ones.
 */
async function auditAccessibility(page: Page, screen: string): Promise<void> {
    const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    for (const { id, impact, nodes } of violations) {
        for (const node of nodes) {
            accessibilityProblems.push(
                `${screen}: ${id} (${impact}) ${node.target.join(' ')}: ${node.any[0]?.message ?? node.failureSummary}`,
            );
        }
    }
}

/** Called once, after the flows of a file (afterAll). */
export function expectAccessibleScreens(): void {
    expect(accessibilityProblems.splice(0), 'accessibility problems on the captured screens').toEqual([]);
}

/** The field is marked as invalid, has the focus and announces this message. */
export async function expectFocusedError(field: Locator, message: string | RegExp): Promise<void> {
    await expect(field).toBeFocused();
    await expect(field).toHaveAttribute('aria-invalid', 'true');
    await expect(field).toHaveAccessibleDescription(message);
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
