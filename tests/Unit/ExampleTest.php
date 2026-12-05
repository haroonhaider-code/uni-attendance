<?php
// Yeh sirf ek misaal (example) test hai — is se pata chalta hai ke PHPUnit setup theek chal raha hai.
namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ExampleTest extends TestCase
{
    /**
     * Yeh test sirf yeh check karta hai ke 'true' waqai 'true' hai — matlab test runner theek kaam kar raha hai.
     */
    public function test_that_true_is_true(): void
    {
        $this->assertTrue(true);
    }
}
