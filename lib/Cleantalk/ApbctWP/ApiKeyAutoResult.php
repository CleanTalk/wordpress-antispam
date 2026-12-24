<?php

namespace Cleantalk\ApbctWP;

/**
 * The outcome of automatic access key registration, independent of its presentation.
 */
class ApiKeyAutoResult
{
    /**
     * Access key on success; null on failure.
     *
     * @var string|null
     */
    private $api_key;

    /**
     * User token returned by the API, if any.
     *
     * @var string|null
     */
    private $user_token;

    /**
     * API error on failure; null on success.
     *
     * @var ApiKeyError|null
     */
    private $error;

    /**
     * @param string|null $api_key Access key on success.
     * @param string|null $user_token Token returned by the API, if any.
     * @param ApiKeyError|null $error Error on failure.
     */
    private function __construct(?string $api_key, ?string $user_token, ?ApiKeyError $error)
    {
        $this->api_key = $api_key;
        $this->user_token = $user_token;
        $this->error = $error;
    }

    /**
     * Create a successful registration result.
     *
     * @param string $api_key Validated access key.
     * @param string|null $user_token Optional token returned by the API.
     * @return self
     */
    public static function success(string $api_key, ?string $user_token = null): self
    {
        return new self($api_key, $user_token, null);
    }

    /**
     * Create a failed registration result.
     *
     * @param ApiKeyError $error Normalized API error.
     * @return self
     */
    public static function failure(ApiKeyError $error): self
    {
        return new self(null, null, $error);
    }

    /**
     * Whether the registration produced an access key.
     *
     * @return bool
     */
    public function isSuccess(): bool
    {
        return $this->api_key !== null;
    }

    /**
     * @return string|null Access key, or null on failure.
     */
    public function getApiKey(): ?string
    {
        return $this->api_key;
    }

    /**
     * @return string|null Token returned by the API, if any.
     */
    public function getUserToken(): ?string
    {
        return $this->user_token;
    }

    /**
     * @return ApiKeyError|null Error on failure, or null on success.
     */
    public function getError(): ?ApiKeyError
    {
        return $this->error;
    }
}
