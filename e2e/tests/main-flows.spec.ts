import { type APIRequestContext, expect, test } from '@playwright/test';
import { cnpj, expectAccessibleScreens, expectFocusedError, selectByText, shot, signIn, video } from './helpers';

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

/** Waits for the queue worker to deliver an e-mail and returns its HTML. */
async function mailHtml(request: APIRequestContext, query: string): Promise<string> {
    let id = '';
    await expect
        .poll(
            async () => {
                const inbox = await request.get(`${MAILPIT_URL}/api/v1/search`, { params: { query } });
                const { messages } = (await inbox.json()) as { messages: { ID: string }[] };
                id = messages[0]?.ID ?? '';
                return id;
            },
            { message: `e-mail in Mailpit: ${query}`, timeout: 30_000 },
        )
        .not.toBe('');
    return ((await (await request.get(`${MAILPIT_URL}/api/v1/message/${id}`)).json()) as { HTML: string }).HTML;
}

test.describe.configure({ mode: 'serial' });

test.afterAll(() => expectAccessibleScreens());

test('public pages and login errors', video('paginas-publicas-e-login'), async ({ page, request }) => {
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

test('dev login, CRUDs, purchase flow and stock', video('cadastros-compra-e-estoque'), async ({ page }) => {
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
    const drafts = page.locator('[data-draft-notice]');
    await expect(drafts).toContainText(/em rascunho ainda não (foi enviado|foram enviados) ao fornecedor/);
    await shot(page, '09b-painel-rascunho');
    await drafts.getByRole('link', { name: 'Ver rascunhos' }).click();
    await expect(page).toHaveURL(/situacao=draft/);
    // The draft just created is in the filtered list.
    await expect(page.locator(`a[href$="${new URL(orderUrl).pathname}"]`)).toBeVisible();
    await page.goto(orderUrl);

    await page.getByRole('button', { name: 'Enviar ao fornecedor' }).click();
    const receiving = page.getByLabel(`Quantidade recebida de ${product.name}`);
    await expect(receiving).toBeVisible();
    await receiving.fill('10');
    await page.getByRole('button', { name: 'REGISTRAR RECEBIMENTO' }).click();
    await expect(page.locator('.alerta-sucesso')).toContainText('Recebimento registrado');
    await expect(page.locator('p strong').first()).toHaveText('Recebido');
    await shot(page, '10-pedido-recebido');

    await page.goto('/estoque');
    // The board opens on the first warehouse by code, which may be one of an earlier run.
    await selectByText(page.locator('#stock-warehouse'), warehouse.code);
    // The search sits by the balance, with a visible label, and clears in one click.
    await page.getByLabel('Buscar produto').fill(`nada-${run}`);
    await expect(page.getByText(`Nenhum produto encontrado para “nada-${run}”`)).toBeVisible();
    await page.getByRole('button', { name: 'Limpar filtros' }).click();
    await expect(page.getByLabel('Buscar produto')).toHaveValue('');
    await page.getByLabel('Buscar produto').fill(product.sku);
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

    await page.goto('/auditoria');
    await expect(page.getByText('Criado por:').first()).toBeVisible();
    await expect(page.getByText('created_by')).toHaveCount(0);
    // Clearing sits next to the filters, not on a line of its own.
    const until = await page.getByLabel('Até').boundingBox();
    const clear = await page.getByRole('button', { name: 'Limpar filtros' }).boundingBox();
    expect(Math.abs((until!.y + until!.height / 2) - (clear!.y + clear!.height / 2))).toBeLessThan(8);
});

test('API with a token created on the tokens page', video('token-da-api'), async ({ page, request }) => {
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

test('a forgotten password, and a change that signs out the other browser', video('esqueci-e-trocar-senha'), async ({ page, request, browser }) => {
    const email = `senha${run}@example.com`;
    await page.goto('/cadastro');
    await page.getByLabel('Nome da empresa').fill(`Empresa Senha ${run}`);
    await page.getByLabel('Seu nome').fill('Pessoa Esquecida');
    await page.getByLabel('E-mail').fill(email);
    await page.getByLabel('Senha', { exact: true }).fill('senha-antiga-1');
    await page.getByLabel('Confirme a senha').fill('senha-antiga-1');
    await page.getByRole('button', { name: 'CRIAR CONTA' }).click();
    await expect(page).toHaveURL(/\/painel$/);

    // Another browser of the same person, signed in with the old password.
    const other = await browser.newContext({ locale: 'pt-BR' });
    const otherPage = await other.newPage();
    await signIn(otherPage, email, 'senha-antiga-1');
    await page.getByRole('button', { name: 'Sair' }).click();

    // The answer is the same for an e-mail without an account.
    await page.goto('/entrar');
    await page.getByRole('link', { name: 'Esqueci minha senha' }).click();
    for (const address of [`ninguem${run}@example.com`, email]) {
        await page.getByLabel('E-mail').fill(address);
        await page.getByRole('button', { name: 'ENVIAR LINK' }).click();
        await expect(page.getByRole('status')).toContainText('Se houver uma conta com este e-mail');
        await expect(page.getByLabel('E-mail')).toHaveValue('');
    }
    await shot(page, '18-esqueci-senha');

    const html = await mailHtml(request, `to:"${email}" subject:"nova senha"`);
    const link = html.match(/href="([^"]*\/redefinir-senha\/[^"]+)"/)?.[1];
    expect(link, 'reset link in the e-mail').toBeTruthy();
    const reset = new URL(link!.replaceAll('&amp;', '&'));

    await page.goto(reset.pathname + reset.search);
    await expect(page.getByLabel('E-mail')).toHaveValue(email);
    await page.getByLabel('Nova senha', { exact: true }).fill('curta');
    await page.getByLabel('Confirme a nova senha').fill('curta');
    await page.getByRole('button', { name: 'SALVAR NOVA SENHA' }).click();
    await expectFocusedError(page.getByLabel('Nova senha', { exact: true }), /pelo menos 8 caracteres/);
    await shot(page, '18b-nova-senha-erro');
    await page.getByLabel('Nova senha', { exact: true }).fill('senha-nova-2');
    await page.getByLabel('Confirme a nova senha').fill('senha-nova-2');
    await page.getByRole('button', { name: 'SALVAR NOVA SENHA' }).click();
    await expect(page.getByRole('status')).toContainText('Senha alterada. Entre com a nova senha.');
    // Only the new password is left to type.
    await expect(page.getByLabel('E-mail ou usuário')).toHaveValue(email);
    await expect(page.getByLabel('Senha', { exact: true })).toBeFocused();
    await shot(page, '18c-senha-criada');

    // The used link says so as soon as it opens, with the way to ask for another.
    await page.goto(reset.pathname + reset.search);
    await expect(page.getByRole('alert')).toContainText('Este link não vale mais');
    await expect(page.getByRole('button', { name: 'SALVAR NOVA SENHA' })).toHaveCount(0);
    await shot(page, '18d-link-usado');
    await page.getByRole('link', { name: 'Pedir outro link' }).click();
    await expect(page.getByLabel('E-mail')).toHaveValue(email);

    await otherPage.goto('/painel');
    await expect(otherPage).toHaveURL(/\/entrar$/);
    await signIn(otherPage, email, 'senha-nova-2');

    // Signed in: the change keeps this browser and drops the other one.
    await signIn(page, email, 'senha-nova-2');
    await page.getByRole('link', { name: 'Trocar senha' }).click();
    const change = async (current: string): Promise<void> => {
        await page.getByLabel('Senha atual').fill(current);
        await page.getByLabel('Nova senha', { exact: true }).fill('senha-final-3');
        await page.getByLabel('Confirme a nova senha').fill('senha-final-3');
        await page.getByRole('button', { name: 'TROCAR SENHA' }).click();
    };
    await change('senha-antiga-1');
    await expectFocusedError(page.getByLabel('Senha atual'), 'A senha atual não confere.');
    await shot(page, '19-trocar-senha-erro');
    await change('senha-nova-2');
    await expect(page.getByRole('status')).toContainText('Senha alterada.');
    await page.goto('/painel');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(`Empresa Senha ${run}`);
    await otherPage.goto('/painel');
    await expect(otherPage).toHaveURL(/\/entrar$/);
    await mailHtml(request, `to:"${email}" subject:"alterada"`);
    await other.close();
});

test('phone layout of the main screens', video('telas-no-celular'), async ({ page }) => {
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

    // Audit and stock rows are cards on a phone: every cell, with its column name, inside the screen.
    for (const [path, column] of [['/auditoria', 'Alterações'], ['/estoque', 'Situação']] as const) {
        await page.goto(path);
        const cell = page.locator(`.tabela-cartoes td[data-label="${column}"]`).first();
        await expect(cell).toBeVisible();
        const box = await cell.boundingBox();
        expect(box && box.x + box.width, `${column} goes past the right edge on ${path}`).toBeLessThanOrEqual(390);
    }

    // No screen scrolls sideways on a phone, the tokens page and its two-column form included.
    for (const path of ['/painel', '/produtos', '/estoque', '/compras', '/auditoria', '/equipe', '/equipe/tokens']) {
        await page.goto(path);
        const width = await page.evaluate(() => document.documentElement.scrollWidth);
        expect(width, `${path} scrolls sideways on a phone`).toBeLessThanOrEqual(390);
    }

    await page.getByRole('button', { name: /sair/i }).first().click().catch(() => undefined);
});

test('a session that expired while the page was open is said in Portuguese', video('sessao-expirada'), async ({ page }) => {
    await signIn(page);
    await page.goto('/compras');
    let dialogs = 0;
    page.on('dialog', (dialog) => {
        dialogs += 1;
        void dialog.dismiss();
    });

    // A 419 (session gone, or the page older than the deploy). Laravel 13 lets a same-origin
    // request without a session through, so the answer is simulated.
    await page.route(/\/livewire[^/]*\/update/, (route) => route.fulfill({ status: 419, body: '' }));
    await page.getByLabel('Situação').selectOption('todos');
    const expired = page.getByRole('alert').filter({ hasText: 'Esta página expirou.' });
    await expect(expired).toBeVisible();
    await expect(expired.getByRole('button', { name: 'Recarregar' })).toBeFocused();
    expect(dialogs, 'Livewire showed its own dialog, in English').toBe(0);
    await shot(page, '30-sessao-expirada');

    await page.unroute(/\/livewire[^/]*\/update/);
    await expired.getByRole('button', { name: 'Recarregar' }).click();
    await expect(expired).toBeHidden();
});
