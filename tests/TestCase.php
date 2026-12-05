<?php
// Yeh base test class hai — Laravel ke asli TestCase se bani hai; saare tests isi ko extend karte hain.
namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    // Yahan koi extra setup nahi — zaroorat parne par common test setup yahin likha jayega.
}
