<?php

namespace App\Support;

use App\Mail\ShrangTransactionalMail;
use App\Services\OwnerAlertRecipient;
use App\Services\OwnerAlertState;
use App\Services\VitalMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class PageErrorAlert
{
    public function __construct(private OwnerAlertState $state, private OwnerAlertRecipient $recipient) {}

    public function send(Request $request, Throwable $error): void
    {
        if (app()->runningUnitTests() && !(Mail::getFacadeRoot() instanceof \Illuminate\Support\Testing\Fakes\MailFake)) {
            return;
        }
        // Only use application-defined paths. Query strings and bound values may be credentials.
        $page = '/'.ltrim($request->route()?->uri() ?? 'unknown', '/');
        $now = now()->utc();
        $due = $this->state->locked(function () use ($page, $now) {
            $history = array_filter($this->state->read('page-errors.json'),
                fn ($until) => $until > $now->timestamp);
            if (isset($history[$page])) {
                return false;
            }
            $history[$page] = $now->timestamp + 3600;
            $this->state->write('page-errors.json', $history);

            return true;
        }, mail: true);

        if (!$due || !($recipient = $this->recipient->forDelivery())) {
            return;
        }

        $origin = rtrim(config('app.url'), '/');
        $class = get_class($error);
        $sections = [[
            'label' => __('page_alert.label', [], 'en'),
            'summary' => $origin.$page,
            'lines' => [
                str_contains($class, '@anonymous') ? 'Throwable' : $class,
                $this->message($error),
            ],
        ]];
        VitalMail::send('Owner alert', fn () => Mail::send((new ShrangTransactionalMail(
            'Shrang needs attention', 'emails.owner-alert', [
                'sections' => $sections, 'occurredAt' => $now->format('Y-m-d H:i:s').' UTC',
                'adminUrl' => $origin.'/admin',
            ]
        ))->to($recipient)));
    }

    private function message(Throwable $error): string
    {
        // Arbitrary exception text can contain SQL bindings, credentials or provider bodies.
        // Reconstruct known diagnostics from trusted identifiers, never forward free text.
        $text = $error->getMessage();
        if (preg_match('/^Missing required parameter for \[Route: ([\w.-]+)\].*?\[Missing parameter: (\w+)\]/', $text, $match)) {
            $route = app('router')->getRoutes()->getByName($match[1]);
            if ($route && in_array($match[2], $route->parameterNames(), true)) {
                return "Missing required parameter for [Route: {$match[1]}] [Missing parameter: {$match[2]}].";
            }
        }
        foreach (['Undefined array key', 'Undefined variable', 'Attempt to read property', 'Call to a member function',
            'SQLSTATE', 'Allowed memory size', 'Maximum execution time', 'Division by zero', 'Server Error'] as $prefix) {
            if (str_starts_with($text, $prefix)) {
                return $prefix;
            }
        }

        return __('page_alert.withheld', ['file' => basename($error->getFile()), 'line' => $error->getLine()], 'en');
    }
}
