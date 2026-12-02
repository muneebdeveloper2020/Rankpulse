<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class RankAlertDigest extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $digestDate, public Collection $alerts) {}

    public function build(): self
    {
        return $this->subject("RankPulse: daily ranking alerts · {$this->digestDate}")
            ->text('emails.rank-alert-digest');
    }
}
