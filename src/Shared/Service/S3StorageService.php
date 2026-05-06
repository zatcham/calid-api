<?php

declare(strict_types=1);
// src/Service/S3StorageService.php

namespace App\Shared\Service;

use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;

class S3StorageService
{
    private S3Client $s3Client;

    public function __construct(S3Client $s3Client)
    {
        $this->s3Client = $s3Client;
    }

    /**
     * Upload a file to S3.
     * @param string $filePath The local path to the file to upload
     * @param string $fileName The name of the file in S3
     * @return string|null The public URL of the uploaded file, or null on failure
     */
    public function uploadFile(string $filePath, string $fileName): ?string
    {
        try {
            $result = $this->s3Client->putObject([
                'Bucket' => $this->getBucketName(),
                'Key' => 'uploads/' . $fileName, // uploads is public path on s3
                'SourceFile' => $filePath,
                'ACL' => 'public', // Make the object publicly accessible
            ]);

            return $result['ObjectURL'] ?? null;
        } catch (S3Exception $e) {
            // Handle exception (log or throw)
            error_log('Failed to upload file to S3: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Get a presigned URL for downloading a file from S3.
     * @param string $fileName The name of the file in S3
     * @return string|null The presigned URL for downloading the file, or null on failure
     */
    public function getPresignedUrl(string $fileName): ?string
    {
        try {
            $cmd = $this->s3Client->getCommand('GetObject', [
                'Bucket' => $this->getBucketName(),
                'Key' => $fileName,
            ]);

            $request = $this->s3Client->createPresignedRequest($cmd, '+1 hour');
            return (string) $request->getUri();
        } catch (S3Exception $e) {
            // Handle exception (log or throw)
            error_log('Failed to generate presigned URL for file: ' . $e->getMessage());
            return null;
        }
    }

    public function uploadObject(string $key, string $body): void
    {
        $this->s3Client->putObject([
            'Bucket' => $this->getBucketName(),
            'Key' => $key,
            'Body' => $body,
        ]);
    }

    public function getObject(string $key): string
    {
        $result = $this->s3Client->getObject([
            'Bucket' => $this->getBucketName(),
            'Key' => $key,
        ]);

        return (string) $result['Body'];
    }

    private function getBucketName(): string
    {
        $bucket = $_ENV['S3_BUCKET'] ?? '';
        if ($bucket === '') {
            throw new \RuntimeException('S3_BUCKET is not configured');
        }

        return $bucket;
    }
}
