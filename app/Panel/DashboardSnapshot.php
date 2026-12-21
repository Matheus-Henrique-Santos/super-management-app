<?php

namespace App\Panel;

use App\Support\Money;

/**
 * The numbers on the company panel, computed together by DashboardMetrics.
 */
final readonly class DashboardSnapshot
{
    public function __construct(
        /** Units on hand × cheapest current supplier cost. */
        public Money $stockValue,
        public int $stockUnits,
        /** Products with stock on hand but no supplier cost, left out of the value. */
        public int $unpricedProducts,
        /** Product/warehouse pairs below the product's minimum stock. */
        public int $belowMinimum,
        /** Of those, how many have nothing left at all. */
        public int $outOfStock,
        /** Submitted or partially received orders. */
        public int $openOrders,
        /** Value still to be delivered on the open orders. */
        public Money $openOrdersValue,
        /** Open orders past their expected delivery date. */
        public int $overdueOrders,
        /** Orders written but not sent to the supplier yet. */
        public int $draftOrders,
    ) {}
}
