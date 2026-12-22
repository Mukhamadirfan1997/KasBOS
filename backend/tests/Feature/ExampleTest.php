<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_root_mengarahkan_ke_halaman_login(): void
    {
        $this->get('/')->assertRedirect('/login');
    }
}
