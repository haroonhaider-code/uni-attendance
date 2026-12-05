<?php
// Yeh misaal (example) feature test hai — home page (/) khul kar 200 status deta hai ya nahi, yeh check karta hai.
namespace Tests\Feature;

// RefreshDatabase yahan use nahi ho raha — is test ko database ki zaroorat nahi.
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * Yeh test check karta hai ke app ka home page (/) load ho kar kamyab jawab (200) deta hai.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }
}
