<?php

namespace Init\Review\Support;

readonly class ReviewSubjectDefinition
{
    public function __construct(
        public string $modelClass,
        public string $label,
        public string $recordLabelAttribute,
    ) {
    }
}
