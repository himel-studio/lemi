<?php

namespace App\Notifications;

use App\Models\UserInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UserInvitationNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly UserInvitation $invitation,
        public readonly string $rawToken,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $frontendUrl = rtrim((string) config('app.frontend_url'), '/');
        $acceptUrl = $frontendUrl.'/accept-invitation?token='.urlencode($this->rawToken);
        $roleLabel = $this->invitation->role->label();
        $expiresAt = $this->invitation->expires_at->utc()->toDayDateTimeString().' UTC';
        $greeting = $this->invitation->name ? 'Hello '.$this->invitation->name.',' : 'Hello,';

        return (new MailMessage)
            ->subject('You have been invited to '.config('app.name'))
            ->greeting($greeting)
            ->line('You have been invited to join '.config('app.name').' as '.$roleLabel.'.')
            ->action('Accept Invitation', $acceptUrl)
            ->line('This invitation will expire on '.$expiresAt.'.')
            ->line('If you did not expect this invitation, you can ignore this email.');
    }
}
