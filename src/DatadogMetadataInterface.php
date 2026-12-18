<?php

namespace Ggiraud\DatadogToolkit;

interface DatadogMetadataInterface
{
    /**
     * Entity context prefixes each key with entity.; implementations must exclude personal data.
     * User context keeps its separate DDTrace\set_user() contract.
     *
     * @return array<string, scalar|null>
     */
    public function getDatadogMetadata(): array;
}
