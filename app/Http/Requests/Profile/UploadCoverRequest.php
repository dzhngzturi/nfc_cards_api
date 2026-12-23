<?php

namespace App\Http\Requests\Profile;

use App\Services\Profile\ProfileMediaType;

class UploadCoverRequest extends ProfileImageRequest
{
    protected function type(): ProfileMediaType
    {
        return ProfileMediaType::Cover;
    }
}
