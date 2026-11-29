<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * ログインしていない人がトップの URL を開くと、HomeController の __invoke() がログイン画面に移すことを確かめる。
     *
     * @return void 返す値はない
     */
    public function test_guest_redirects_to_login(): void
    {
        $response = $this->get('/');

        $response->assertRedirect('/login');
    }
}
