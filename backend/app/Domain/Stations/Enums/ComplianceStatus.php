<?php

namespace App\Domain\Stations\Enums;

enum ComplianceStatus: string
{
    case Draft = 'draft';
    case DocumentsRequired = 'documents_required';
    case SubmittedForReview = 'submitted_for_review';
    case UnderInspection = 'under_inspection';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Suspended = 'suspended';
    case Expired = 'expired';
}
