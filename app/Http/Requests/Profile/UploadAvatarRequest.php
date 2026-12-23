<?php

namespace App\Http\Requests\Profile;

use App\Services\Profile\ProfileMediaType;

class UploadAvatarRequest extends ProfileImageRequest
{
    protected function type(): ProfileMediaType
    {
        return ProfileMediaType::Avatar;
    }
}
