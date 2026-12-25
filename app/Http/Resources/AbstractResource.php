<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

abstract class AbstractResource extends JsonResource
{
    private const API_RESPONSE_STATUS_FIELD = 'status';
    private const API_RESPONSE_STATUS_SUCCESS = 'success';
    private const API_RESPONSE_STATUS_ERROR = 'error';

    public function __construct($resource)
    {
        $this->successResponse();

        parent::__construct($resource);
    }

    public function successResponse(): self
    {
        return $this->additional([self::API_RESPONSE_STATUS_FIELD => self::API_RESPONSE_STATUS_SUCCESS]);
    }

    public function errorResponse(): self
    {
        return $this->additional([self::API_RESPONSE_STATUS_FIELD => self::API_RESPONSE_STATUS_ERROR]);
    }
}
