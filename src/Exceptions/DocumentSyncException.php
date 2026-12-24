<?php

declare(strict_types=1);

namespace Foxws\Docs\Exceptions;

use Foxws\Docs\Models\Version;
use RuntimeException;
use Throwable;

/**
 * Thrown by SyncVersionDocuments when a file can't be stored, e.g. because
 * its front matter isn't valid YAML. Names the file, and is only thrown
 * once the version's other files have been synced.
 */
final class DocumentSyncException extends RuntimeException
{
    public function __construct(Version $version, string $path, Throwable $previous)
    {
        parent::__construct(
            "docs:sync couldn't store [{$path}] of [{$version->project->slug}@{$version->name}]: {$previous->getMessage()}",
            previous: $previous,
        );
    }
}
