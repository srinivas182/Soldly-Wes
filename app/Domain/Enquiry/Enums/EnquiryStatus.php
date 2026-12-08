<?php

namespace App\Domain\Enquiry\Enums;

enum EnquiryStatus: string
{
    case New = 'new';
    case Replied = 'replied';
    case Closed = 'closed';
    case Spam = 'spam';
}
