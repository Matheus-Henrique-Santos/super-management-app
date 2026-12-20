import { expect, test } from '@playwright/test';
import { cnpj, expectAccessibleScreens, expectFocusedError, selectByText, shot, signIn } from './helpers';

// One company, one story: register a supplier, a warehouse and a product, buy it,
// receive it, see it in stock and read it back through the API. Unique codes per run
// so the suite can be repeated against the same database; the lists are searched, since
// earlier runs may fill the first page.
const run = String(Date.now()).slice(-6);
const supplier = { name: `Fornecedor E2E ${run} Ltda`, tradeName: `E2E Suprimentos ${run}`, cnpj: cnpj(`7${run}1`) };
const warehouse = { code: `E2E${run}`, name: `Depósito E2E ${run}` };
const product = { sku: `E2E-${run}`, name: `Caixa E2E organização ${run}` };

/** Where the stack delivers its e-mails; validate passes the port when it is not the default. */
const MAILPIT_URL = `http://localhost:${process.env.MAILPIT_PORT ?? '8035'}`;

test.describe.configure({ mode: 'serial' });

test.afterAll(() => expectAccessibleScreens());

test('public pages and login errors', async ({ page, request }) => {
    await page.goto('/');
    await shot(page, '01-home');

    // The contact message reaches the team's inbox (queue worker and Mailpit of the stack).
    await page.goto('/contato');
    await page.getByLabel('Nome').fill(`Visitante ${run}`);
    await page.getByLabel('Telefone').fill('(11) 98765-4321');
    await page.getByLabel('E-mail').fill(`visitante${run}@example.com`);
    await page.getByLabel('Motivo do contato').selectOption({ label: 'Dúvida' });
    await page.getByLabel('Mensagem').fill('Gostaria de saber como funciona o estoque por filial.');
    await page.getByRole('button', { name: 'ENVIAR' }).click();
    await expect(page.getByRole('status')).toContainText('Mensagem enviada!');
    await shot(page, '01b-contato-enviado');

    await expect
        .poll(
            async () => {
                const inbox = await request.get(`${MAILPIT_URL}/api/v1/search`, { params: { query: `subject:"Visitante ${run}"` } });
                const { messages } = (await inbox.json()) as { messages: { Subject: string; ReplyTo: { Address: string }[] }[] };
                return messages.map((m) => [m.Subject, m.ReplyTo[0].Address]);
            },
            { message: 'contact e-mail in Mailpit', timeout: 30_000 },
        )
        .toEqual([[`Dúvida pelo site: Visitante ${run}`, `visitante${run}@example.com`]]);

    await page.goto('/entrar');
    await page.getByLabel('E-mail ou usuário').fill('Matheus');
    await page.getByLabel('Senha').fill('senha-errada');
    await page.getByRole('button', { name: 'ENTRAR' }).click();
    await expectFocusedError(page.getByLabel('E-mail ou usuário'), 'Usuário, e-mail ou senha incorretos.');
    await shot(page, '02-login-erro');
});

test('dev login, CRUDs, purchase flow and stock', async ({ page }) => {
    await signIn(page);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Empresa Demo');
    await shot(page, '03-painel');

    // Supplier: invalid CNPJ first (error state), then a valid one.
    await page.goto('/fornecedores/novo');
    await page.getByLabel('Razão social').fill(supplier.name);
    await page.getByLabel('Nome fantasia').fill(supplier.tradeName);
    await page.getByLabel('CNPJ').fill('11.111.111/1111-11');
    await page.getByLabel('UF').selectOption('SP');
    await page.getByRole('button', { name: 'SALVAR' }).click();
    await expectFocusedError(page.getByLabel('CNPJ'), /CNPJ/);
    await shot(page, '04-fornecedor-erro');

    await page.getByLabel('CNPJ').fill(supplier.cnpj);
    await page.getByLabel('Cidade').fill('Campinas');
    await page.getByRole('button', { name: 'SALVAR' }).click();
    await expect(page).toHaveURL(/\/fornecedores$/);
    await page.goto(`/fornecedores?busca=${run}`);
    await expect(page.getByText(supplier.tradeName).first()).toBeVisible();
    await shot(page, '05-fornecedores');

    await page.goto('/filiais/nova');
    await page.getByLabel('Código').fill(warehouse.code);
    await page.getByLabel('Nome').fill(warehouse.name);
    await page.getByLabel('Cidade').fill('Campinas');
    await page.getByLabel('UF').selectOption('SP');
    await page.getByRole('button', { name: 'SALVAR' }).click();
    await expect(page).toHaveURL(/\/filiais$/);
    await expect(page.getByText(warehouse.name).first()).toBeVisible();
    await shot(page, '06-filiais');

    await page.goto('/produtos/novo');
    await page.getByLabel('SKU').fill(product.sku);
    await page.getByLabel('Nome', { exact: true }).fill(product.name);
    await page.getByLabel('Preço de venda (R$)').fill('39,90');
    await page.getByLabel('Estoque mínimo').fill('5');
    await page.getByRole('button', { name: 'Adicionar fornecedor' }).click();
    await selectByText(page.locator('#link-supplier-0'), supplier.tradeName);
    await page.locator('#link-cost-0').fill('12,50');
    await page.locator('#link-lead-0').fill('4');
    await shot(page, '07-produto-form');
    await page.getByRole('button', { name: 'SALVAR' }).click();
    await expect(page).toHaveURL(/\/produtos$/);
    // The name without its accent finds it too.
    await page.goto(`/produtos?busca=${encodeURIComponent(`e2e organizacao ${run}`)}`);
    await expect(page.getByText(product.sku).first()).toBeVisible();
    await page.goto(`/produtos?busca=${product.sku}`);
    await expect(page.getByText(product.sku).first()).toBeVisible();
    await shot(page, '08-produtos');

    // Purchase order: draft → sent → received.
    await page.goto('/compras/novo');
    await selectByText(page.locator('#order-supplier'), supplier.tradeName);
    await selectByText(page.locator('#order-warehouse'), warehouse.code);
    await selectByText(page.locator('#line-product-0'), product.sku);
    await page.locator('#line-quantity-0').fill('10');
    await page.locator('#line-cost-0').fill('12,50');
    await shot(page, '09-pedido-form');
    await page.getByRole('button', { name: 'CRIAR RASCUNHO' }).click();
    await expect(page).toHaveURL(/\/compras\/\d+$/);
    await expect(page.locator('.alerta-sucesso')).toContainText('criado como rascunho');

    // While it is only a draft, the dashboard reminds that nobody sent it.
    const orderUrl = page.url();
    await page.goto('/painel');
    await expect(page.getByText(/rascunho/i).first()).toBeVisible();
    await shot(page, '09b-painel-rascunho');
    await page.goto(orderUrl);

    await page.getByRole('button', { name: 'Enviar ao fornecedor' }).click();
    const receiving = page.getByLabel(`Quantidade recebida de ${product.name}`);
    await expect(receiving).toBeVisible();
    await receiving.fill('10');
    await page.getByRole('button', { name: 'REGISTRAR RECEBIMENTO' }).click();
    await expect(page.locator('.alerta-sucesso')).toContainText('Recebimento registrado');
    await expect(page.locator('p strong').first()).toHaveText('Recebido');
    await shot(page, '10-pedido-recebido');

    await page.goto(`/estoque?busca=${product.sku}`);
    // The board opens on the first warehouse by code, which may be one of an earlier run.
    await selectByText(page.locator('#stock-warehouse'), warehouse.code);
    const row = page.getByRole('row').filter({ hasText: product.sku });
    await expect(row.first()).toBeVisible();
    await expect(row.first()).toContainText('10');
    // Its history, filtered: the receipt that came from the purchase order.
    await selectByText(page.getByLabel('Movimentações de'), product.sku);
    const history = page.getByRole('region', { name: 'Movimentações' });
    await expect(history.getByRole('row')).toHaveCount(2);
    await expect(history.getByRole('row').nth(1)).toContainText('+10');
    await shot(page, '11-estoque');

    for (const [path, name] of [
        ['/compras', '12-pedidos'],
        ['/reposicao', '13-reposicao'],
        ['/auditoria', '14-auditoria'],
        ['/equipe', '15-equipe'],
        ['/painel', '16-painel-apos-fluxo'],
    ] as const) {
        const response = await page.goto(path);
        expect(response?.status(), path).toBe(200);
        await shot(page, name);
    }
});

test('API with a token created on the tokens page', async ({ page, request }) => {
    await signIn(page);
    await page.goto('/equipe/tokens');
    await page.getByPlaceholder('Nome (ex.: ERP da matriz)').fill(`e2e-${run}`);
    await page.locator('input[name="abilities[]"][value="catalog:read"]').check();
    await page.getByRole('button', { name: 'CRIAR TOKEN' }).click();
    const token = (await page.locator('.token-gerado code').innerText()).trim();
    expect(token.length).toBeGreaterThan(20);
    await shot(page, '17-token-criado');

    const anonymous = await request.get('/api/v1/products', { headers: { Accept: 'application/json' } });
    expect(anonymous.status()).toBe(401);

    const response = await request.get(`/api/v1/products?search=${product.sku}`, {
        headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
    });
    expect(response.status()).toBe(200);
    const body = await response.json();
    expect(body.data.map((item: { sku: string }) => item.sku)).toContain(product.sku);

    // catalog:read only: stock needs another ability.
    const stock = await request.get('/api/v1/stock-levels', {
        headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
    });
    expect(stock.status()).toBe(403);

    // Revoking asks first, also when the form is submitted by script (no event.submitter).
    const row = page.locator('tr', { hasText: `e2e-${run}` });
    page.once('dialog', (dialog) => dialog.dismiss());
    await row.getByRole('button', { name: 'Revogar' }).click();
    await expect(row).toBeVisible();

    let scripted = '';
    page.once('dialog', (dialog) => {
        scripted = dialog.message();
        dialog.dismiss();
    });
    await row.locator('form').evaluate((form: HTMLFormElement) => form.requestSubmit());
    expect(scripted).toContain('Revogar o token');
    await expect(row).toBeVisible();

    page.once('dialog', (dialog) => {
        expect(dialog.message()).toContain(`Revogar o token e2e-${run}?`);
        dialog.accept();
    });
    await row.getByRole('button', { name: 'Revogar' }).click();
    await expect(row).toHaveCount(0);

    const revoked = await request.get('/api/v1/products', {
        headers: { Accept: 'application/json', Authorization: `Bearer ${token}` },
    });
    expect(revoked.status()).toBe(401);
});

test('phone layout of the main screens', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page);
    await shot(page, '20-mobile-painel');

    for (const [path, name] of [
        ['/produtos', '21-mobile-produtos'],
        ['/compras/novo', '22-mobile-pedido-form'],
        ['/estoque', '23-mobile-estoque'],
        ['/compras', '24-mobile-pedidos'],
        ['/reposicao', '25-mobile-reposicao'],
        ['/auditoria', '26-mobile-auditoria'],
    ] as const) {
        await page.goto(path);
        await shot(page, name);
    }

    await page.getByRole('button', { name: /sair/i }).first().click().catch(() => undefined);
});
