<?php

namespace Init\Photon\Pages\Contracts;

use Init\Photon\Search\Support\PhotonSearchPageCandidate;

interface PhotonSearchablePageDefinition extends PhotonPageDefinition
{
    /**
     * @return iterable<int, PhotonSearchPageCandidate>
     */
    public function searchCandidates(string $query, int $limit = 20): iterable;
}
