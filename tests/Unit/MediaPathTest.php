<?php

namespace Tests\Unit;

use App\Support\MediaPath;
use PHPUnit\Framework\TestCase;

class MediaPathTest extends TestCase
{
    public function test_public_path_is_host_independent(): void
    {
        $this->assertSame('/storage/products/card.webp', MediaPath::publicPath('products/card.webp'));
        $this->assertSame('/storage/avatars/avatar.jpg', MediaPath::publicPath('/avatars/avatar.jpg'));
    }
}
