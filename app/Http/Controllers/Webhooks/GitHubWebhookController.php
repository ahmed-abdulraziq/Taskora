<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Support\CurrentCompany;
use App\Domain\GitHub\Actions\HandleGitHubDelivery;
use App\Domain\GitHub\Models\GitHubConnection;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Where a company's GitHub sends pushes and pull requests (T-505). Each
 * company has its own address and secret; a delivery is read only when
 * its X-Hub-Signature-256 matches, and only once.
 */
class GitHubWebhookController extends Controller
{
    /** GitHub's own limit is 25 MB; pushes and pull requests are far smaller. */
    private const MAX_BYTES = 5 * 1024 * 1024;

    public function __invoke(Request $request, string $hook, HandleGitHubDelivery $deliveries, CurrentCompany $current): JsonResponse
    {
        $connection = GitHubConnection::withoutGlobalScopes()->where('hook_id', $hook)->first();
        // A deleted company's GitHub isn't read.
        $company = $connection ? Company::query()->whereKey($connection->company_id)->first() : null;

        if ($connection === null || $company === null || ! $connection->enabled) {
            return response()->json(['message' => 'Not found.'], 404);
        }

        $body = $request->getContent();

        if (strlen($body) > self::MAX_BYTES) {
            return response()->json(['message' => 'Too large.'], 413);
        }

        $signature = (string) $request->header('X-Hub-Signature-256', '');
        $expected = 'sha256='.hash_hmac('sha256', $body, $connection->secret);

        if (! hash_equals($expected, $signature)) {
            return response()->json(['message' => 'Bad signature.'], 401);
        }

        // GitHub sends a delivery again when it didn't hear back in time.
        $delivery = (string) $request->header('X-GitHub-Delivery', '');

        if ($delivery !== '' && ! Cache::add('github-delivery:'.$connection->id.':'.substr($delivery, 0, 64), true, now()->addDay())) {
            return response()->json(['message' => 'Already handled.']);
        }

        $payload = $this->payload($request, $body);

        if ($payload === null) {
            return response()->json(['message' => 'Unreadable payload.'], 422);
        }

        $event = (string) $request->header('X-GitHub-Event', '');
        $tasks = $current->runAs($company, fn () => $deliveries->handle($connection, $event, $payload));

        return response()->json(['message' => $event === 'ping' ? 'pong' : 'ok', 'tasks' => $tasks]);
    }

    /**
     * JSON, or the form GitHub sends when its content type is
     * application/x-www-form-urlencoded.
     *
     * @return array<string, mixed>|null
     */
    private function payload(Request $request, string $body): ?array
    {
        if (str_contains((string) $request->header('Content-Type'), 'application/x-www-form-urlencoded')) {
            parse_str($body, $form);
            $body = is_string($form['payload'] ?? null) ? $form['payload'] : '';
        }

        $data = json_decode($body, true);

        return is_array($data) ? $data : null;
    }
}
