<?php

namespace Init\Comment\Enums;

enum CommentStatus: string
{
    case PUBLISHED = 'published';
    case PENDING = 'pending';
    case REJECTED = 'rejected';
}
