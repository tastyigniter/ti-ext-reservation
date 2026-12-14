<?php

declare(strict_types=1);

namespace Igniter\Reservation\Tests\Mail;

use Igniter\System\Classes\MailManager;
use Igniter\System\Models\MailTemplate;

it('greets the customer in the plain text part of the reservation mails', function(string $code): void {
    $template = new MailTemplate;
    $template->code = $code;
    $template->fillFromView();

    $text = resolve(MailManager::class)->renderText($template->plain_body, [
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'reservation_number' => '12',
        'location_name' => 'Here',
        'status_name' => 'Confirmed',
        'status_comment' => '',
        'reservation_view_url' => 'http://localhost/reservation',
    ])->toHtml();

    expect($text)->toContain('Hi Jane Doe,');
})->with([
    'igniter.reservation::mail.reservation_update',
    'igniter.reservation::mail.reservation_reminder',
]);
