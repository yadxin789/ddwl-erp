<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * 应用骨架检查：未登录访问 / 展示公开门户首页（不再直接跳登录页）。
     */
    public function test_guest_home_page_renders_public_portal(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('DDWL-ERP');
        $response->assertSee('电子厂管理系统');
        $response->assertSee('功能模块');
        $response->assertSee('登录系统');
        $this->assertGuest();
    }

    /**
     * 门户首页不披露登录后的后台菜单。
     */
    public function test_public_portal_does_not_expose_admin_menu(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertDontSee('用户管理');
        $response->assertDontSee('系统运维');
    }
}