<?php

namespace App\Domains\LegalOwnership\Enums;

enum DocumentAccessAction: string
{
    case METADATA_VIEW  = 'metadata_view';
    case FILE_PREVIEW   = 'file_preview';
    case FILE_DOWNLOAD  = 'file_download';
}
