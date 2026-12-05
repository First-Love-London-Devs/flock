<?php

namespace Tests\Unit\Models;

use App\Models\Member;
use PHPUnit\Framework\TestCase;

class MemberAvatarUrlTest extends TestCase
{
    public function test_placeholder_avatar_sends_only_initials(): void
    {
        $member = new Member(['first_name' => 'Grace', 'last_name' => 'Okonkwo']);

        $url = $member->avatar_url;

        $this->assertStringStartsWith('https://ui-avatars.com/api/?name=G+O', $url);
        $this->assertStringNotContainsString('Grace', $url);
        $this->assertStringNotContainsString('Okonkwo', $url);
    }

    public function test_uploaded_picture_is_used_when_present(): void
    {
        $member = new Member(['first_name' => 'Grace', 'last_name' => 'Okonkwo']);
        $member->picture = 'https://example.test/photo.jpg';

        $this->assertSame('https://example.test/photo.jpg', $member->avatar_url);
    }
}
