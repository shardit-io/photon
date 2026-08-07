<?php

namespace Tests\Feature\Photon;

use Init\Photon\VersionedState\Files\BlobReferenceCodec;
use Init\Photon\VersionedState\Files\PermanentBlobReference;
use Init\Photon\VersionedState\Files\StagedBlobReference;
use InvalidArgumentException;
use Tests\TestCase;

class BlobReferenceSecurityTest extends TestCase
{
    public function test_tampered_metadata_is_rejected(): void
    {
        $reference = new StagedBlobReference(
            stagingKey: 'staging/secret.png',
            originalFilename: 'secret.png',
            contentType: 'image/png',
            sizeBytes: 1024,
            checksum: 'abc',
            uploadedBy: 'user-1',
            context: 'default',
            expiresAt: time() + 3600,
        );

        $encoded = BlobReferenceCodec::encode($reference);
        
        // Decode and tamper with metadata
        $prefix = 'photon-blob:';
        $json = base64_decode(substr($encoded, strlen($prefix)));
        $payload = json_decode($json, true);
        
        $payload['uploadedBy'] = 'attacker'; // Tamper!
        
        $tampered = $prefix . base64_encode(json_encode($payload));
        
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid signature in blob reference (tampering detected).');
        
        BlobReferenceCodec::decode($tampered);
    }

    public function test_legacy_raw_keys_are_rejected(): void
    {
        $rawKey = 'secret/admin-data.png';
        
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Missing photon blob reference prefix (legacy raw keys are no longer supported).');
        
        BlobReferenceCodec::decode($rawKey);
    }

    public function test_permanent_blob_reference_is_also_signed(): void
    {
        $reference = new PermanentBlobReference(
            key: 'permanent/file.pdf',
            originalFilename: 'file.pdf',
            contentType: 'application/pdf',
            sizeBytes: 2048,
            checksum: 'def',
        );

        $encoded = BlobReferenceCodec::encode($reference);
        $this->assertStringStartsWith('photon-blob:', $encoded);
        
        $decoded = BlobReferenceCodec::decode($encoded);
        $this->assertInstanceOf(PermanentBlobReference::class, $decoded);
        $this->assertEquals('permanent/file.pdf', $decoded->key);
    }
}
