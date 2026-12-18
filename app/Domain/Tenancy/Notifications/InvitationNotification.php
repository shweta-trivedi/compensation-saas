<?php

namespace App\Domain\Tenancy\Notifications;

use App\Domain\Tenancy\Authorization\Roles;
use App\Domain\Tenancy\Models\Invitation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvitationNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Invitation $invitation,
        private readonly string $token,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $company = $this->invitation->tenant->name;
        $inviter = $this->invitation->inviter->name ?? 'Your administrator';
        $role = Roles::labels()[$this->invitation->role] ?? $this->invitation->role;

        return (new MailMessage)
            ->subject("You're invited to join {$company} on ".config('app.name'))
            ->greeting('Hello!')
            ->line("{$inviter} has invited you to join **{$company}** as **{$role}**.")
            ->action('Accept invitation', route('invitations.show', ['token' => $this->token]))
            ->line('This invitation expires in '.Invitation::VALID_DAYS.' days.')
            ->line('If you were not expecting this invitation, you can ignore this email.');
    }
}
