<?php

namespace App\Support\Mailman;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Thin wrapper around Mailman 3 Core's own REST API (see config/services.php's
 * "mailman.api_url", e.g. http://host:8001/3.1). When "mailman.web_url" is set,
 * writes go through Postorius' mass subscribe/removal forms instead, logged in
 * as a list owner - for hosts that only expose the REST API read-only (same
 * approach as sGIS' Mailman3 class).
 */
class MailmanClient
{
    private const int POSTORIUS_CHUNK_SIZE = 25;

    private readonly ?PostoriusSession $postorius;

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiUser,
        private readonly string $apiKey,
        private readonly bool|string $apiVerifyTls = true,
        ?string $webUrl = null,
        ?string $webUser = null,
        ?string $webPassword = null,
        bool|string $webVerifyTls = true,
    ) {
        $this->postorius = $webUrl ? new PostoriusSession($webUrl, (string) $webUser, (string) $webPassword, $webVerifyTls) : null;
    }

    public static function listCreationEnabled(): bool
    {
        return config('services.mailman.api_url') && config('services.mailman.list_creation');
    }

    /**
     * @return array<int, string> mail hosts of the domains Mailman serves
     */
    public function domains(): array
    {
        return collect(Arr::wrap($this->request()->get('domains')->throw()->json('entries', [])))
            ->map(fn (array $entry): string => (string) $entry['mail_host'])
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Always over REST: Postorius only lets site admins create lists.
     *
     * @return string the new list's list_id
     */
    public function createList(string $name, string $mailHost, ?string $owner = null): string
    {
        $location = $this->request()->asForm()->post('lists', ['fqdn_listname' => "{$name}@{$mailHost}"])->throw()->header('Location');
        $listId = $location !== '' ? basename(rtrim($location, '/')) : "{$name}.{$mailHost}";

        if ($owner) {
            try {
                $this->request()->asForm()->post('members', ['list_id' => $listId, 'subscriber' => $owner, 'role' => 'owner'])->throw();
            } catch (Throwable $e) {
                // The list exists already, so it still gets mapped.
                Log::warning("Mailman: could not make {$owner} owner of {$listId}: {$e->getMessage()}");
            }
        }

        return $listId;
    }

    public function listExists(string $listId): bool
    {
        $response = $this->request()->get("lists/{$listId}");

        return $response->status() !== 404 && $response->throw()->successful();
    }

    /**
     * @return array<int, MailmanMember>
     */
    public function listMembers(string $listId, string $role = 'member'): array
    {
        return $this->mapMembers($this->request()->get("lists/{$listId}/roster/{$role}")->throw());
    }

    /**
     * Fetches several rosters concurrently instead of one after another.
     *
     * @param  array<int, string>  $listIds
     * @param  int<0, max>  $concurrency
     * @return array<string, array<int, MailmanMember>|Throwable> keyed by list id
     */
    public function listMembersMany(array $listIds, string $role = 'member', int $concurrency = 10): array
    {
        $responses = Http::pool(fn (Pool $pool): array => array_map(
            fn (string $listId) => $this->configure($pool->as($listId))->get("lists/{$listId}/roster/{$role}"),
            $listIds,
        ), $concurrency);

        $results = [];
        foreach ($listIds as $listId) {
            $response = $responses[$listId] ?? null;
            try {
                if ($response instanceof Throwable) {
                    throw $response;
                }
                if ($response === null) {
                    throw new RuntimeException("No roster response for list {$listId}.");
                }
                $results[$listId] = $this->mapMembers($response->throw());
            } catch (Throwable $e) {
                $results[$listId] = $e;
            }
        }

        return $results;
    }

    /**
     * @return array<int, MailmanMember>
     */
    private function mapMembers(Response $response): array
    {
        return collect(Arr::wrap($response->json('entries', [])))
            ->map(fn (array $entry): MailmanMember => new MailmanMember(
                $entry['email'],
                $entry['self_link'],
                ($entry['subscription_mode'] ?? null) === 'as_user',
            ))
            ->all();
    }

    /**
     * pre_verified/pre_confirmed/pre_approved all bypass Mailman's normal
     * opt-in confirmation mail - appropriate here because the DB-driven role
     * membership this syncs from is already the authoritative source of
     * truth for who belongs where (same principle as ldap:sync-roles/-groups
     * writing LDAP's uniqueMember directly, with no separate approval step).
     *
     * @param  array<int, string>  $emails
     * @return array<string, string> failed address => reason
     */
    public function subscribe(string $listId, array $emails): array
    {
        if ($emails === []) {
            return [];
        }

        if ($this->postorius instanceof PostoriusSession) {
            return $this->viaPostorius($this->postorius, $listId, 'mass_subscribe', $emails, true, [
                'pre_verified' => 'on',
                'pre_confirmed' => 'on',
                'pre_approved' => 'on',
            ]);
        }

        $failed = [];
        foreach ($emails as $email) {
            try {
                $this->request()
                    ->asForm()
                    ->post('members', [
                        'list_id' => $listId,
                        'subscriber' => $email,
                        'role' => 'member',
                        'pre_verified' => 'true',
                        'pre_confirmed' => 'true',
                        'pre_approved' => 'true',
                    ])
                    ->throw();
            } catch (Throwable $e) {
                $failed[$email] = $e->getMessage();
            }
        }

        return $failed;
    }

    /**
     * $members are entries from listMembers(); over REST each one's
     * selfLink is deleted directly, so Mailman's member-id URL scheme
     * never has to be known here.
     *
     * @param  array<int, MailmanMember>  $members
     * @return array<string, string> failed address => reason
     */
    public function unsubscribe(string $listId, array $members): array
    {
        if ($members === []) {
            return [];
        }

        if ($this->postorius instanceof PostoriusSession) {
            $failed = $this->viaPostorius($this->postorius, $listId, 'mass_removal', $this->emails($members), false);

            foreach ($members as $member) {
                if ($member->asUser && isset($failed[$member->email])) {
                    $failed[$member->email] .= '; the membership belongs to a Mailman user account, which some Mailman versions cannot remove by address';
                }
            }

            return $failed;
        }

        $failed = [];
        foreach ($members as $member) {
            try {
                $this->request()->delete($member->selfLink)->throw();
            } catch (Throwable $e) {
                $failed[$member->email] = $e->getMessage();
            }
        }

        return $failed;
    }

    private function request(): PendingRequest
    {
        return $this->configure(Http::createPendingRequest());
    }

    private function configure(PendingRequest $request): PendingRequest
    {
        return $request->withBasicAuth($this->apiUser, $this->apiKey)
            ->baseUrl(rtrim($this->baseUrl, '/').'/')
            ->withOptions(['verify' => $this->apiVerifyTls])
            ->timeout(10);
    }

    /**
     * @param  array<int, MailmanMember>  $members
     * @return array<int, string>
     */
    private function emails(array $members): array
    {
        return array_map(fn (MailmanMember $member): string => $member->email, $members);
    }

    /**
     * Adds moderators. Postorius has no mass form for them, so they go one by one.
     *
     * @param  'moderator'  $role
     * @param  array<int, string>  $emails
     * @return array<string, string> failed address => reason
     */
    public function addRole(string $listId, string $role, array $emails): array
    {
        if ($emails === []) {
            return [];
        }

        if ($this->postorius instanceof PostoriusSession) {
            return $this->viaPostoriusRole($this->postorius, $listId, $role, $emails, true);
        }

        $failed = [];
        foreach ($emails as $email) {
            try {
                $this->request()->asForm()->post('members', ['list_id' => $listId, 'subscriber' => $email, 'role' => $role])->throw();
            } catch (Throwable $e) {
                $failed[$email] = $e->getMessage();
            }
        }

        return $failed;
    }

    /**
     * @param  'moderator'  $role
     * @param  array<int, MailmanMember>  $members  entries from listMembers($listId, $role)
     * @return array<string, string> failed address => reason
     */
    public function removeRole(string $listId, string $role, array $members): array
    {
        if ($members === []) {
            return [];
        }

        if ($this->postorius instanceof PostoriusSession) {
            return $this->viaPostoriusRole($this->postorius, $listId, $role, $this->emails($members), false);
        }

        $failed = [];
        foreach ($members as $member) {
            try {
                $this->request()->delete($member->selfLink)->throw();
            } catch (Throwable $e) {
                $failed[$member->email] = $e->getMessage();
            }
        }

        return $failed;
    }

    /**
     * Subscriptions Mailman holds back for confirmation ("subscriber") or
     * moderator approval ("moderator").
     *
     * @return array<string, PendingSubscription> keyed by lowercased address
     */
    public function pendingSubscriptions(string $listId): array
    {
        $entries = $this->request()->get("lists/{$listId}/requests")->throw()->json('entries', []);

        return collect(Arr::wrap($entries))
            ->where('type', 'subscription')
            ->mapWithKeys(fn (array $entry): array => [strtolower((string) $entry['email']) => new PendingSubscription(
                (string) $entry['token'],
                (string) ($entry['token_owner'] ?? 'unknown'),
            )])
            ->all();
    }

    /**
     * Drops a pending subscription without notifying anyone. A stale one
     * (e.g. an old, never confirmed self sign-up) otherwise makes Mailman
     * refuse a pre-approved subscribe with a 409.
     */
    public function discardPendingSubscription(string $listId, PendingSubscription $request): void
    {
        if ($this->postorius instanceof PostoriusSession) {
            $this->postorius->discardSubscription($listId, $request);

            return;
        }

        $this->request()->asForm()->post("lists/{$listId}/requests/{$request->token}", ['action' => 'discard'])->throw();
    }

    /**
     * @return array<string, PendingSubscription>
     */
    private function pendingRequests(string $listId): array
    {
        try {
            return $this->pendingSubscriptions($listId);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * One mass form submission for all $emails. Postorius reports
     * per-address problems only as (localized) flash messages, so the
     * roster afterwards is what decides which addresses failed.
     *
     * @param  array<int, string>  $emails
     * @param  array<string, string>  $fields
     * @return array<string, string> failed address => reason
     */
    private function viaPostorius(PostoriusSession $postorius, string $listId, string $form, array $emails, bool $subscribed, array $fields = []): array
    {
        $failed = [];
        $submitted = [];
        $notices = [];
        $discardErrors = [];

        try {
            $postorius->login();
        } catch (Throwable $e) {
            return array_fill_keys($emails, $e->getMessage());
        }

        if ($subscribed) {
            foreach ($this->pendingRequests($listId) as $email => $request) {
                if (in_array($email, array_map(strtolower(...), $emails), true)) {
                    try {
                        $this->discardPendingSubscription($listId, $request);
                    } catch (Throwable $e) {
                        // Still try to subscribe; reported below if that fails too.
                        $discardErrors[$email] = $e->getMessage();
                    }
                }
            }
        }

        // Chunked so each form response stays well within the HTTP timeout.
        foreach (array_chunk($emails, self::POSTORIUS_CHUNK_SIZE) as $chunk) {
            try {
                $chunkNotices = $postorius->submitForm("postorius/lists/{$listId}/{$form}/", ['emails' => implode("\n", $chunk)] + $fields);
                array_push($submitted, ...$chunk);
                foreach ($chunk as $email) {
                    $notices[$email] = $chunkNotices;
                }
            } catch (Throwable $e) {
                $failed += array_fill_keys($chunk, $e->getMessage());
            }
        }

        if ($submitted === []) {
            return $failed;
        }

        try {
            $roster = array_map(strtolower(...), $this->emails($this->listMembers($listId)));
        } catch (Throwable $e) {
            return $failed + array_fill_keys($submitted, $e->getMessage());
        }

        $pending = null;
        foreach ($submitted as $email) {
            if (in_array(strtolower($email), $roster, true) === $subscribed) {
                continue;
            }

            $reason = [$subscribed ? 'still not subscribed after the Postorius request' : 'still subscribed after the Postorius request'];

            // Prefer messages naming this address; a chunk's other messages may still explain it.
            $own = array_filter($notices[$email], fn (string $notice): bool => stripos($notice, $email) !== false);
            if ($own !== [] || $notices[$email] !== []) {
                $reason[] = 'Postorius: '.implode(' | ', $own ?: $notices[$email]);
            }

            if ($subscribed) {
                $pending ??= $this->pendingRequests($listId);
                if (isset($pending[strtolower($email)])) {
                    $reason[] = 'pending in Mailman, waiting for '.$pending[strtolower($email)]->owner;
                }
                if (isset($discardErrors[strtolower($email)])) {
                    $reason[] = 'discarding the pending request failed: '.$discardErrors[strtolower($email)];
                }
            }

            $failed[$email] = implode('; ', $reason);
        }

        return $failed;
    }

    /**
     * @param  'moderator'  $role
     * @param  array<int, string>  $emails
     * @return array<string, string> failed address => reason
     */
    private function viaPostoriusRole(PostoriusSession $postorius, string $listId, string $role, array $emails, bool $add): array
    {
        try {
            $postorius->login();
        } catch (Throwable $e) {
            return array_fill_keys($emails, $e->getMessage());
        }

        $failed = [];
        $notices = [];
        foreach ($emails as $email) {
            try {
                $notices[$email] = $add
                    ? $postorius->submitForm("postorius/lists/{$listId}/members/{$role}/", ['email' => $email, 'display_name' => ''], 'name="email"')
                    : $postorius->submitForm("postorius/lists/{$listId}/remove/{$role}/".rawurlencode($email), [], 'csrfmiddlewaretoken');
            } catch (Throwable $e) {
                $failed[$email] = $e->getMessage();
            }
        }

        $submitted = array_diff($emails, array_keys($failed));
        if ($submitted === []) {
            return $failed;
        }

        // Postorius answers with a 200 either way, so the roster decides.
        try {
            $roster = array_map(strtolower(...), $this->emails($this->listMembers($listId, $role)));
        } catch (Throwable $e) {
            return $failed + array_fill_keys($submitted, $e->getMessage());
        }

        foreach ($submitted as $email) {
            if (in_array(strtolower($email), $roster, true) !== $add) {
                $failed[$email] = ($add ? "still not {$role} after the Postorius request" : "still {$role} after the Postorius request")
                    .($notices[$email] !== [] ? '; Postorius: '.implode(' | ', $notices[$email]) : '');
            }
        }

        return $failed;
    }
}
