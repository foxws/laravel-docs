<?php

declare(strict_types=1);

namespace Foxws\Docs\Jobs;

use Foxws\Docs\Actions\DiscoverLatestVersion;
use Foxws\Docs\Actions\PruneOldVersions;
use Foxws\Docs\Actions\SyncProjectFiles;
use Foxws\Docs\Actions\SyncVersionDocuments;
use Foxws\Docs\Models\Project;
use Foxws\Docs\Models\Version;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

final class SyncProjectDocuments implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** The extra tries are for waiting on the lock, not for repeating a failed sync. */
    public int $maxExceptions = 1;

    public bool $failOnTimeout = true;

    public function __construct(
        public readonly string $projectSlug,
    ) {}

    /**
     * Every release by the overlap lock counts as an attempt, so allow enough
     * of them to outlast the lock: with a worker's default of one try, the
     * waiting job would fail and cancel the rest of its chain.
     */
    public function tries(): int
    {
        $releaseAfter = max(1, (int) config('docs.sync.queue.overlap_release_after', 30));
        $expireAfter = (int) config('docs.sync.queue.overlap_expires_after', 600);

        return (int) ceil($expireAfter / $releaseAfter) + 2;
    }

    /**
     * Keyed by project slug, so two syncs of the same project never run at
     * the same time — a second dispatch (e.g. an overlapping schedule run)
     * is released back onto the queue to retry instead of processing
     * alongside the first.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping($this->projectSlug))
                ->releaseAfter((int) config('docs.sync.queue.overlap_release_after', 30))
                ->expireAfter((int) config('docs.sync.queue.overlap_expires_after', 600)),
        ];
    }

    public function handle(
        SyncVersionDocuments $syncVersionDocuments,
        DiscoverLatestVersion $discoverLatestVersion,
        PruneOldVersions $pruneOldVersions,
        SyncProjectFiles $syncProjectFiles,
    ): void {
        $project = Project::findBySlug($this->projectSlug);

        // The project may have been removed between dispatch and processing.
        if (! $project) {
            return;
        }

        $discoverLatestVersion->handle($project);
        $pruneOldVersions->handle($project);

        // A version that fails to sync is reported and retried on the next
        // run, without failing the job: that would cancel the rest of the chain.
        $project->versions->each(function (Version $version) use ($syncVersionDocuments) {
            try {
                $syncVersionDocuments->handle($version);
            } catch (HttpClientException|RuntimeException $e) {
                report($e);
            }
        });

        $syncProjectFiles->handle($project);
    }
}
