<?php

declare(strict_types=1);

use Foxws\Docs\Exceptions\EmptySourceTreeException;
use Foxws\Docs\Jobs\SyncProjectDocuments;
use Foxws\Docs\Models\Document;
use Foxws\Docs\Models\Project;
use Foxws\Docs\Models\Version;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    // These tests exercise the job's sync, not version auto-discovery.
    Http::fake(['api.github.com/repos/*/releases/latest' => Http::response(null, 404)]);
});

it('syncs every version of the project matching its slug', function () {
    $project = Project::factory()->create(['slug' => 'example', 'github_repository' => 'foxws/example']);
    Version::factory()->create(['project_id' => $project->id, 'ref' => 'main']);

    Http::fake([
        'api.github.com/repos/foxws/example/git/trees/main*' => Http::response([
            'sha' => 'root-tree-sha',
            'tree' => [
                ['path' => 'docs/installation.md', 'mode' => '100644', 'type' => 'blob', 'sha' => 'blob-sha-a', 'size' => 512, 'url' => '...'],
            ],
            'truncated' => false,
        ], 200),
        'raw.githubusercontent.com/foxws/example/root-tree-sha/docs/installation.md' => Http::response("---\ntitle: Installation\n---\n\n# Installation", 200),
    ]);

    $this->app->call([new SyncProjectDocuments('example'), 'handle']);

    $this->assertDatabaseCount('documents', 1);

    $document = Document::query()->where('source_path', 'docs/installation.md')->firstOrFail();
    expect($document->title)->toBe('Installation');
});

it('reports and continues instead of failing the job when a version\'s raw git tree comes back completely empty', function () {
    $project = Project::factory()->create(['slug' => 'example', 'github_repository' => 'foxws/example']);
    $version = Version::factory()->create(['project_id' => $project->id, 'ref' => 'main']);

    Http::fake([
        'api.github.com/repos/foxws/example/git/trees/main*' => Http::response([
            'sha' => 'root-tree-sha',
            'tree' => [],
            'truncated' => false,
        ], 200),
    ]);

    Exceptions::fake();

    $this->app->call([new SyncProjectDocuments('example'), 'handle']);

    $version->refresh();
    expect($version->last_synced_at)->toBeNull();

    Exceptions::assertReported(EmptySourceTreeException::class);
});

it('reports a version that fails to sync instead of failing the job, so the chain carries on', function () {
    config()->set('docs.github.retry.times', 1);

    $project = Project::factory()->create(['slug' => 'example', 'github_repository' => 'foxws/example']);
    $version = Version::factory()->create(['project_id' => $project->id, 'ref' => 'main']);

    Http::fake([
        'api.github.com/repos/foxws/example/git/trees/main*' => Http::response(['message' => 'Forbidden'], 403),
    ]);

    Exceptions::fake();

    $this->app->call([new SyncProjectDocuments('example'), 'handle']);

    expect($version->refresh()->last_synced_at)->toBeNull();

    Exceptions::assertReported(RequestException::class);
});

it('no-ops when the project slug no longer resolves to a registered project', function () {
    $this->app->call([new SyncProjectDocuments('missing'), 'handle']);

    $this->assertDatabaseCount('documents', 0);
});

it('is keyed for overlap protection by its own project slug, not shared with other projects', function () {
    $middleware = (new SyncProjectDocuments('example'))->middleware();

    expect($middleware)->toHaveCount(1);
    expect($middleware[0])->toBeInstanceOf(WithoutOverlapping::class);
    expect($middleware[0]->key)->toBe('example');

    $otherMiddleware = (new SyncProjectDocuments('other'))->middleware();

    expect($otherMiddleware[0]->key)->toBe('other');
});

it('stores the project root files', function () {
    config()->set('docs.sync.additional_files', ['README.md']);

    Project::factory()->create(['slug' => 'example', 'github_repository' => 'foxws/example']);

    Http::fake([
        'api.github.com/repos/foxws/example/git/trees/HEAD*' => Http::response([
            'sha' => 'root-tree-sha',
            'tree' => [['path' => 'README.md', 'mode' => '100644', 'type' => 'blob', 'sha' => 'readme-sha', 'size' => 64, 'url' => '...']],
            'truncated' => false,
        ], 200),
        'raw.githubusercontent.com/foxws/example/root-tree-sha/README.md' => Http::response('Intro.', 200),
    ]);

    $this->app->call([new SyncProjectDocuments('example'), 'handle']);

    expect(Project::findBySlug('example')?->file('README.md')?->body)->toBe('Intro.');
});

it('waits for an overlapping sync of the same project instead of failing on a worker with one try', function () {
    config()->set('queue.default', 'database');
    config()->set('docs.sync.queue.overlap_release_after', 0);

    Schema::create('jobs', function (Blueprint $table) {
        $table->id();
        $table->string('queue')->index();
        $table->longText('payload');
        $table->unsignedTinyInteger('attempts');
        $table->unsignedInteger('reserved_at')->nullable();
        $table->unsignedInteger('available_at');
        $table->unsignedInteger('created_at');
    });

    Event::fake([JobFailed::class]);

    $job = new SyncProjectDocuments('missing');
    $lock = Cache::lock($job->middleware()[0]->getLockKey($job), 600);
    $lock->get();

    SyncProjectDocuments::dispatch('missing');

    $this->artisan('queue:work', ['--once' => true, '--tries' => 1]);
    $this->artisan('queue:work', ['--once' => true, '--tries' => 1]);

    $lock->release();

    $this->artisan('queue:work', ['--once' => true, '--tries' => 1]);

    Event::assertNotDispatched(JobFailed::class);
    expect(DB::table('jobs')->count())->toBe(0);
});
