<?php

namespace App\Notifications;

use App\Models\MessageAssistance;
use App\Notifications\Concerns\CanauxSelonParametres;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Au client ou au propriétaire : un conseiller VIVI a répondu dans l'assistance (site et application). */
class ReponseAssistance extends Notification
{
    use CanauxSelonParametres, Queueable;

    public function __construct(public readonly MessageAssistance $message) {}

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('L’assistance VIVI vous a répondu')
            ->greeting('Bonjour '.$notifiable->name.',')
            ->line('Un conseiller VIVI a répondu à votre message :')
            ->line($this->message->texte !== '' ? '« '.Str::limit($this->message->texte, 300).' »' : 'Il vous a envoyé un fichier : '.$this->message->fichier_nom.'.')
            ->action('Lire et répondre', route('assistance'))
            ->salutation('L’équipe VIVI');
    }

    public function toSms(object $notifiable): string
    {
        return 'VIVI : l’assistance a répondu à votre message. Ouvrez l’application ou '.route('assistance');
    }

    protected function cibleNotification(): array
    {
        return ['ecran' => 'assistance'];
    }
}
