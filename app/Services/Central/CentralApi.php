<?php

namespace App\Services\Central;

use App\Models\Admin\BasicDetail;
use App\Models\Admin\SiteSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The reseller's part of ServerAvatar's API, signed in with this panel's licence key. It answers for
 * every server of the reseller, whichever customer's it is: who may use which one is decided here in
 * the panel, before asking (VerifyOwnership, CentralServers).
 */
class CentralApi
{
    /** @return array<int, array{id: int, name: string}> */
    public function organizations(): array
    {
        return $this->send('GET', 'organizations');
    }

    /** @throws CentralException the name is taken, or no server may be added now */
    public function checkName(string $name): void
    {
        $this->send('GET', 'servers/check', ['organization_id' => $this->organizationId(), 'name' => $name]);
    }

    /** @return array<string, mixed> the server, with its `install_command` */
    public function addServer(string $name, string $stack): array
    {
        return $this->send('POST', 'servers', ['organization_id' => $this->organizationId(), 'name' => $name, 'stack' => $stack]);
    }

    /** @return array<string, mixed> */
    public function server(int $id): array
    {
        return $this->send('GET', "servers/{$id}");
    }

    /** @return array<string, mixed> */
    public function findByIp(string $ip): array
    {
        return $this->send('GET', 'servers/find', ['ip' => $ip]);
    }

    /** Asks the server itself now. */
    public function isReachable(int $id): bool
    {
        return ($this->request('POST', "servers/{$id}/status-check")['meta']['reachable'] ?? null) === true;
    }

    /** A one-time address that signs in to the server's panel. */
    public function loginLink(int $id): string
    {
        $url = $this->send('POST', "servers/{$id}/login-link")['url'] ?? null;

        return is_string($url) && str_starts_with($url, 'https://') ? $url : throw CentralException::unavailable();
    }

    /** ServerAvatar compares the address with the server's own and deletes nothing when they differ. */
    public function deleteServer(int $id, ?string $ip): void
    {
        $this->request('DELETE', "servers/{$id}", array_filter(['ip' => $ip]));
    }

    /**
     * The reseller's own Whitelabel.
     *
     * @return array{name: ?string, tag_line: ?string, color: ?string, images: array<int, string>}|null null: there is none
     */
    public function branding(): ?array
    {
        $brand = $this->request('GET', 'branding')['data'] ?? null;
        if (! is_array($brand)) {
            return null;
        }
        $text = fn (string $key): ?string => is_string($brand[$key] ?? null) ? trim($brand[$key]) : null;
        $color = strtolower(ltrim((string) $text('color'), '#'));

        return [
            'name' => $text('name'),
            'tag_line' => $text('tag_line'),
            'color' => preg_match('/\A[0-9a-f]{6}\z/', $color) ? $color : null,
            'images' => array_values(array_filter((array) ($brand['images'] ?? []), 'is_string')),
        ];
    }

    /** One of its images as a file; null when it can't be had now. */
    public function brandingImage(string $image): ?string
    {
        try {
            return $this->ask('GET', 'branding/images/'.rawurlencode($image))->body();
        } catch (CentralException) {
            return null;
        }
    }

    private function organizationId(): int
    {
        return (int) SiteSetting::query()->value('sa_org_id');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int|string, mixed> the answer's `data`
     */
    private function send(string $method, string $path, array $data = []): array
    {
        $answer = $this->request($method, $path, $data)['data'] ?? null;

        return is_array($answer) ? $answer : throw CentralException::unavailable();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws CentralException
     */
    private function request(string $method, string $path, array $data = []): array
    {
        $body = $this->ask($method, $path, $data)->json();

        return is_array($body) ? $body : [];
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws CentralException
     */
    private function ask(string $method, string $path, array $data = []): Response
    {
        $key = BasicDetail::query()->where('key', 'license_key')->first()?->value;

        try {
            $response = Http::withToken((string) $key)->acceptJson()->connectTimeout(5)->timeout(30)->withoutRedirecting()
                ->send($method, rtrim((string) config('app.serveravatar'), '/').'/api/v1/reseller-panel/'.$path, [$method === 'GET' ? 'query' : 'json' => $data]);
        } catch (ConnectionException) {
            throw CentralException::unavailable();
        }

        if ($response->successful()) {
            return $response;
        }
        $body = $response->json();
        // Only a refusal in ServerAvatar's own words counts as one; a proxy's error page says nothing.
        if ($response->clientError() && is_array($body) && is_string($body['message'] ?? null)) {
            throw CentralException::refused($response->status(), is_string($body['code'] ?? null) ? $body['code'] : null, $body['message']);
        }

        throw CentralException::unavailable();
    }
}
