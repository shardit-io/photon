<?php

use Tests\Support\IsolatedPhotonDocumentsTestCase;
use Tests\Support\SqliteProfileBoundaryTestCase;
use Tests\TestCase;

uses(TestCase::class)->in('Feature');
uses(IsolatedPhotonDocumentsTestCase::class)->in('Documents');
uses(SqliteProfileBoundaryTestCase::class)->in('Sqlite');
