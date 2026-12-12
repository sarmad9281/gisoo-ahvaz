<?php

declare(strict_types=1);

/**
 * کنترلر پایه — گیسو بیوتی
 */

abstract class Controller
{
    /** رندر ویو داخل لی‌اوت اصلی */
    protected function render(string $view, array $data = [], int $status = 200): void
    {
        view($view, $data, $status);
    }
}
