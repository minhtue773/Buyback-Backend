<?php

namespace App\Enums;

enum TradeInOrderStatus: string
{
    case Pending = 'pending';
    case PriceSupported = 'price_supported';
    case WaitingCustomer = 'waiting_customer';
    case CustomerAccepted = 'customer_accepted';
    case CustomerRejected = 'customer_rejected';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
}
