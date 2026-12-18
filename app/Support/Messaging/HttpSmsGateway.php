<?php

namespace App\Support\Messaging;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Sends messages through any SMS provider with a plain HTTP API: the
 * address, the method, and the names of its "to", "message" and "sender"
 * fields come from the dashboard's SMS settings (SmsSetting) or
 * `services.sms.http`, with the account's user name and password under the
 * provider's own field names, a bearer token, and any fixed fields it
 * needs (an API key, a message type). A reply that isn't 2xx — or, when
 * `success_match` is set, doesn't contain that text — counts as refused.
 * No connection, a 429 or a 5xx is a temporary refusal, worth trying again.
 * The address must be public (ProviderUrlGuard), the request goes to the
 * address checked, redirects are not followed, and the provider's answer is
 * logged for the platform, never shown to the company.
 */
class HttpSmsGateway implements SmsGateway
{
    /**
     * @param  array{url: ?string, method: string, token: ?string, username_param?: ?string, username?: ?string, password_param?: ?string, password?: ?string, to_param: string, message_param: string, sender_param: ?string, sender: ?string, extra_params: ?string, success_match: ?string, phone_format: string}  $config
     */
    public function __construct(private array $config, private string $countryCode) {}

    public function send(string $phone, string $body): void
    {
        if (blank($this->config['url'])) {
            throw new SmsDeliveryFailed(__('The SMS gateway\'s sending address is not set.'));
        }

        parse_str((string) $this->config['extra_params'], $extra);

        $fields = [
            ...$extra,
            $this->config['to_param'] => $this->config['phone_format'] === 'local'
                ? PhoneNumber::digits($phone)
                : PhoneNumber::international($phone, $this->countryCode),
            $this->config['message_param'] => $body,
        ];

        if (filled($this->config['sender']) && filled($this->config['sender_param'])) {
            $fields[$this->config['sender_param']] = $this->config['sender'];
        }

        foreach (['username', 'password'] as $credential) {
            if (filled($this->config[$credential.'_param'] ?? null) && filled($this->config[$credential] ?? null)) {
                $fields[$this->config[$credential.'_param']] = $this->config[$credential];
            }
        }

        $request = $this->request();

        try {
            $response = strtolower($this->config['method']) === 'get'
                ? $request->get($this->config['url'], $fields)
                : $request->asForm()->post($this->config['url'], $fields);
        } catch (ConnectionException $exception) {
            // The request went out but no answer came back in time: the provider may have sent it, so a retry could send it twice.
            if (str_contains($exception->getMessage(), 'Operation timed out')) {
                throw new SmsDeliveryFailed(__('The SMS gateway did not confirm the message in time; check it was not delivered before sending it again.'), previous: $exception, isUnconfirmed: true);
            }

            Log::warning('SMS gateway unreachable', ['error' => $exception->getMessage()]);

            throw new SmsDeliveryFailed(__('Could not reach the SMS gateway.'), isTemporary: true, previous: $exception);
        }

        $successMatch = $this->config['success_match'];

        if (! $response->successful() || (filled($successMatch) && ! str_contains($response->body(), $successMatch))) {
            Log::warning('SMS gateway refused', ['status' => $response->status(), 'body' => Str::limit($response->body(), 300)]);

            throw new SmsDeliveryFailed(
                __('The SMS gateway refused to send (HTTP :status).', ['status' => $response->status()]),
                isTemporary: $response->tooManyRequests() || $response->serverError(),
            );
        }
    }

    /**
     * The request to the provider: its address checked (ProviderUrlGuard)
     * and pinned, no redirects, short timeouts, and its token if any.
     *
     * @throws SmsDeliveryFailed when the address is not allowed
     */
    public function request(): PendingRequest
    {
        $pinnedAddress = ProviderUrlGuard::check((string) $this->config['url']);
        $request = Http::connectTimeout(5)->timeout(15)->withoutRedirecting()->acceptJson();

        if ($pinnedAddress !== null) {
            $request = $request->withOptions(['curl' => [CURLOPT_RESOLVE => [$pinnedAddress]]]);
        }

        return filled($this->config['token']) ? $request->withToken($this->config['token']) : $request;
    }

    public function deliversMessages(): bool
    {
        return true;
    }
}
