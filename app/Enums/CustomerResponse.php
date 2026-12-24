<?php

namespace App\Enums;

enum CustomerResponse: string
{
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Negotiating = 'negotiating';
    case NoResponse = 'no_response';
}
