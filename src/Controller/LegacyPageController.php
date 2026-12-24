<?php

declare(strict_types=1);

namespace BikeBazaar\Controller;

final class LegacyPageController
{
    public function show(string $page): void
    {
        require BASE_PATH . '/' . $page;
    }
}
