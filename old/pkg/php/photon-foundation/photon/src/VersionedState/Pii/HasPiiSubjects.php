<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Pii;

/**
 * Marker contract for events whose payload carries PII (EncryptedField VOs).
 * Implementing this interface opts the event into the encryption hook in
 * Serializer and declares which key-store subject each EncryptedField property
 * is routed to.
 */
interface HasPiiSubjects
{
    /**
     * Map of property-name => subject-id. A list<string> form (subject ids
     * with integer keys) is also accepted; in that case the first id covers
     * every EncryptedField property on the event.
     *
     * Subject ids are passed verbatim to PiiKeyStore for key get/create/destroy
     * routing — typically an aggregate id (profile id, user id, message id).
     *
     * @return array<string, string>|list<string>
     */
    public function getPiiSubjects(): array;
}
