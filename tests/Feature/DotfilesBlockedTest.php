<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Dotfiles block hain (Haroon, 2026-12-09): .env, .git waghera kabhi
 * public na khulein. Ye test do cheezein check karta hai: app in
 * paths par 404 deti hai, aur block wale rules ship hone wali
 * config files mein maujood hain.
 *
 * Ye sirf block check karta hai, koi route ya data nahi badalta.
 */
class DotfilesBlockedTest extends TestCase
{
    public function test_env_is_not_reachable(): void
    {
        $this->get('/.env')->assertNotFound();
    }

    public function test_git_config_is_not_reachable(): void
    {
        $this->get('/.git/config')->assertNotFound();
    }

    public function test_git_head_is_not_reachable(): void
    {
        $this->get('/.git/HEAD')->assertNotFound();
    }

    public function test_htaccess_is_not_reachable(): void
    {
        $this->get('/.htaccess')->assertNotFound();
    }

    public function test_env_templates_are_not_reachable(): void
    {
        $this->get('/.env.example')->assertNotFound();
        $this->get('/.env.production.example')->assertNotFound();
    }

    public function test_dotfile_inside_a_folder_is_not_reachable(): void
    {
        $this->get('/foo/.env')->assertNotFound();
    }

    public function test_real_pages_still_work(): void
    {
        $this->get('/login')->assertOk();
    }

    public function test_root_htaccess_blocks_dotfiles(): void
    {
        $contents = file_get_contents(base_path('.htaccess'));

        $this->assertNotFalse($contents);
        $this->assertStringContainsString('<FilesMatch "^\\.">', $contents);
        $this->assertStringContainsString('Require all denied', $contents);
        $this->assertStringContainsString('RewriteRule (^|/)\\. - [F,L]', $contents);
        $this->assertStringContainsString('.well-known', $contents);
    }

    public function test_public_htaccess_blocks_dotfiles(): void
    {
        $contents = file_get_contents(base_path('public/.htaccess'));

        $this->assertNotFalse($contents);
        $this->assertStringContainsString('<FilesMatch "^\\.">', $contents);
        $this->assertStringContainsString('Require all denied', $contents);
        $this->assertStringContainsString('RewriteRule (^|/)\\. - [F,L]', $contents);
        $this->assertStringContainsString('.well-known', $contents);
    }

    public function test_deploy_docs_nginx_dotfile_block(): void
    {
        $contents = file_get_contents(base_path('DEPLOY.md'));

        $this->assertNotFalse($contents);
        $this->assertStringContainsString('location ~ /\\.', $contents);
        $this->assertStringContainsString('deny all;', $contents);
        $this->assertStringContainsString('location ~ /\\.well-known/', $contents);
    }

    public function test_env_is_gitignored(): void
    {
        $contents = file_get_contents(base_path('.gitignore'));

        $this->assertNotFalse($contents);
        $this->assertStringContainsString('.env', $contents);
    }
}
