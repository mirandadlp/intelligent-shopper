<?php

namespace Tests\Unit\Security;

use App\Services\Security\RobotsTxt;
use PHPUnit\Framework\TestCase;

class RobotsTxtTest extends TestCase
{
    public function test_wildcard_group_rules(): void
    {
        $rules = RobotsTxt::parse("User-agent: *\nDisallow: /checkout\nAllow: /checkout/help\n", 'intelligentwishlistbot');
        $this->assertFalse(RobotsTxt::evaluate($rules, '/checkout/cart'));
        $this->assertTrue(RobotsTxt::evaluate($rules, '/checkout/help/faq'));
        $this->assertTrue(RobotsTxt::evaluate($rules, '/products/1'));
    }

    public function test_specific_agent_group_takes_precedence(): void
    {
        $body = "User-agent: *\nAllow: /\n\nUser-agent: IntelligentWishlistBot\nDisallow: /\n";
        $rules = RobotsTxt::parse($body, 'intelligentwishlistbot');
        $this->assertFalse(RobotsTxt::evaluate($rules, '/anything'));
        $this->assertTrue(RobotsTxt::evaluate(RobotsTxt::parse($body, 'otherbot'), '/anything'));
    }

    public function test_grouped_user_agents_comments_and_empty_disallow(): void
    {
        $body = "# comment\nUser-agent: a\nUser-agent: *\nDisallow: # nothing\n";
        $this->assertTrue(RobotsTxt::evaluate(RobotsTxt::parse($body, 'bot'), '/x'));
    }

    public function test_wildcards_and_end_anchor(): void
    {
        $rules = RobotsTxt::parse("User-agent: *\nDisallow: /*.pdf$\nDisallow: /search?*q=\n", 'bot');
        $this->assertFalse(RobotsTxt::evaluate($rules, '/files/a.pdf'));
        $this->assertTrue(RobotsTxt::evaluate($rules, '/files/a.pdf.html'));
        $this->assertFalse(RobotsTxt::evaluate($rules, '/search?page=1&q=shoes'));
    }

    public function test_no_rules_allows_everything(): void
    {
        $this->assertTrue(RobotsTxt::evaluate([], '/'));
    }
}
