<?php

namespace App\Enums;

enum ActivityEvent: string
{
    case RequestCreated = 'request.created';
    case RequestUpdated = 'request.updated';
    case RequestSent = 'request.sent';
    case RequestViewed = 'request.viewed';
    case ItemAdded = 'item.added';
    case ItemRemoved = 'item.removed';
    case ItemAnswered = 'item.answered';
    case ItemFileUploaded = 'item.file_uploaded';
    case ItemFileRemoved = 'item.file_removed';
    case ReminderSent = 'reminder.sent';
    case ReminderScheduled = 'reminder.scheduled';
    case ReminderRescheduled = 'reminder.rescheduled';
    case ReminderSkipped = 'reminder.skipped';
    case RequestSubmitted = 'request.submitted';
    case RequestCompleted = 'request.completed';
    case RequestReopened = 'request.reopened';
    case RequestArchived = 'request.archived';
    case RequestCancelled = 'request.cancelled';
    case RequestDeleted = 'request.deleted';
    case FileDownloaded = 'file.downloaded';
    case ZipDownloaded = 'zip.downloaded';
    case PortalLinkRegenerated = 'portal_link.regenerated';
    case PlanActivated = 'plan.activated';

    public function label(): string
    {
        return __('app.events.'.$this->value);
    }
}
