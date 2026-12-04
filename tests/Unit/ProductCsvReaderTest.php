<?php

use App\Catalog\Import\InvalidProductCsv;
use App\Catalog\Import\ProductCsvReader;

function productCsvPath(string $contents): string
{
    $path = (string) tempnam(sys_get_temp_dir(), 'products-csv');
    file_put_contents($path, $contents);

    return $path;
}

it('reads comma separated rows keyed by their line, trimming values', function () {
    $rows = (new ProductCsvReader)->read(productCsvPath(
        "sku,nome,unidade,preco,estoque_minimo,estoque_maximo\n".
        " cx-1 , Caixa ,cx,\"1.234,56\",10,50\n".
        "\n".
        "LT-2,Lata,un,9.90,,\n"
    ));

    expect($rows)->toBe([
        2 => ['sku' => 'cx-1', 'nome' => 'Caixa', 'unidade' => 'cx', 'preco' => '1.234,56', 'estoque_minimo' => '10', 'estoque_maximo' => '50'],
        4 => ['sku' => 'LT-2', 'nome' => 'Lata', 'unidade' => 'un', 'preco' => '9.90', 'estoque_minimo' => '', 'estoque_maximo' => ''],
    ]);
});

it('accepts the semicolon, BOM and Windows-1252 file Excel saves in pt-BR, in any column order', function () {
    $csv = "\xEF\xBB\xBF".mb_convert_encoding(
        "Nome;SKU;Preco;Unidade;Estoque_Maximo;Estoque_Minimo\r\nSabão em pó;SB-1;12,50;kg;;3\r\n",
        'Windows-1252',
        'UTF-8',
    );

    $rows = (new ProductCsvReader)->read(productCsvPath($csv));

    expect($rows[2])->toMatchArray(['sku' => 'SB-1', 'nome' => 'Sabão em pó', 'preco' => '12,50', 'unidade' => 'kg', 'estoque_minimo' => '3']);
});

it('rejects a header with missing or unknown columns', function () {
    (new ProductCsvReader)->read(productCsvPath("sku,nome,unidade,preço,estoque_minimo\nA,B,un,1,0\n"));
})->throws(InvalidProductCsv::class, 'faltam as colunas preco, estoque_maximo; colunas desconhecidas: preço');

it('rejects a repeated column', function () {
    (new ProductCsvReader)->read(productCsvPath("sku,sku,nome,unidade,preco,estoque_minimo,estoque_maximo\n"));
})->throws(InvalidProductCsv::class, 'a coluna sku aparece mais de uma vez');

it('rejects a file without product rows', function (string $contents) {
    (new ProductCsvReader)->read(productCsvPath($contents));
})->with([
    'empty file' => '',
    'header only' => "sku,nome,unidade,preco,estoque_minimo,estoque_maximo\n\n",
])->throws(InvalidProductCsv::class, 'nenhuma linha de produto');

it('rejects a file above the row limit', function () {
    $csv = "sku,nome,unidade,preco,estoque_minimo,estoque_maximo\n"
        .str_repeat("A,B,un,1,0,\n", ProductCsvReader::MAX_ROWS + 1);

    (new ProductCsvReader)->read(productCsvPath($csv));
})->throws(InvalidProductCsv::class, 'limite de 10000 linhas');
