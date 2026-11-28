<?php

namespace App\Domains\Partner\Enums;

enum FeedSourceType: string
{
    case JSON_PUSH = 'json_push';
    case CSV_UPLOAD = 'csv_upload';
    case API_PULL = 'api_pull';
}
