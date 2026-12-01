<?php

namespace App\Enums;

enum StockMovementType: string
{
    case Receipt = 'receipt';
    case Reserve = 'reserve';
    case Release = 'release';
    case Dispatch = 'dispatch';
    case Adjustment = 'adjustment';
    case RmaRestock = 'rma_restock';
    case RmaReplaceDispatch = 'rma_replace_dispatch';
}
