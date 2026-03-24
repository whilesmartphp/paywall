<?php

namespace Whilesmart\Paywall\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_CLASS)]
class RequiresFeature
{
    public function __construct(
        public string $feature,
        public ?string $message = null,
        public ?string $redirectTo = null,
        public bool $strict = true
    ) {}
}
