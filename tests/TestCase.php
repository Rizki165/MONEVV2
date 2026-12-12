<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Database tes hanya satu, jadi cabang bawaan memakai koneksi tes itu
        config(['cabang.daftar' => ['RFS' => ['nama' => 'Taman Rafflesia', 'connection' => config('database.default')]]]);
    }
}
