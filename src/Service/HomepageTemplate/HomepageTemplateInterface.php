<?php

namespace App\Service\HomepageTemplate;

interface HomepageTemplateInterface
{
    public function render(array $orgData): string;
}
