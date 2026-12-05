<?php

namespace App\Enums;

/**
 * What an API token may do. Each token gets the smallest set its integration needs;
 * the member's role still applies on top (see the policies), so a token never
 * does more than the person who issued it could do in the browser.
 */
enum ApiAbility: string
{
    /** Products and suppliers. */
    case CatalogRead = 'catalog:read';

    /** Warehouses and balances per warehouse. */
    case StockRead = 'stock:read';

    /** Purchase orders and their lines. */
    case PurchasingRead = 'purchasing:read';

    /** Draft purchase orders. */
    case PurchasingWrite = 'purchasing:write';

    public function label(): string
    {
        return match ($this) {
            self::CatalogRead => 'Ler catálogo (produtos e fornecedores)',
            self::StockRead => 'Ler estoque (filiais e saldos)',
            self::PurchasingRead => 'Ler pedidos de compra',
            self::PurchasingWrite => 'Criar pedidos de compra em rascunho',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $ability) {
            $options[$ability->value] = $ability->label();
        }

        return $options;
    }

    /**
     * Labels for the abilities stored on a token, ignoring anything unknown.
     *
     * @param  array<int, mixed>  $values
     * @return list<string>
     */
    public static function labels(array $values): array
    {
        $labels = [];

        foreach ($values as $value) {
            $ability = is_string($value) ? self::tryFrom($value) : null;

            if ($ability !== null) {
                $labels[] = $ability->label();
            }
        }

        return $labels;
    }
}
