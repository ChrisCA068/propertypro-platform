<?php

namespace App\Domains\Partner\Enums;

enum ApiPullAuthType: string
{
    case NONE = 'none';
    case BEARER_TOKEN = 'bearer_token';
    case API_KEY_HEADER = 'api_key_header';
}
