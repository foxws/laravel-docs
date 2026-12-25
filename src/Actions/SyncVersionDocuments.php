<?php

declare(strict_types=1);

namespace Foxws\Docs\Actions;

use Foxws\Docs\Contracts\DocsClient;
use Foxws\Docs\Exceptions\DocumentSyncException;
use Foxws\Docs\Exceptions\EmptySourceTreeException;
use Foxws\Docs\Models\Document;
use Foxws\Docs\Models\Version;
use Foxws\Docs\Support\DocsClientResolver;
use Foxws\Docs\Support\MarkdownDocumentParser;
use Foxws\Docs\Support\TextNormalizer;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use RuntimeException;

final class SyncVersionDocuments
{
    public function __construct(
        private readonly DocsClientResolver $clients,
        private readonly MarkdownDocumentParser $parser,
    ) {}

    /**
     * Prunes documents no longer present at the source, then upserts
     * changed/new ones. Only marks the version synced if both succeed.
     *
     * @throws EmptySourceTreeException if the source returns a completely
     *                                  empty raw tree — deliberately narrower than "no *docs* entries
     *                                  matched" (see filterDocEntries): a repo can legitimately remove
     *                                  all of its own docs/*.md files while still returning a populated
     *                                  tree. Callers decide the policy (skip and continue vs. abort);
     *                                  see SyncDocsCommand/SyncProjectDocuments.
     * @throws HttpClientException if GitHub can't be reached or refuses the request.
     * @throws DocumentSyncException if a file can't be read or stored, once the other files are synced.
     * @throws RuntimeException if a local project's folder can't be read.
     */
    public function handle(Version $version): void
    {
        $project = $version->project;
        $client = $this->clients->forProject($project);

        $tree = $client->fetchTree($project->sourceLocation(), $version->ref);

        if ($tree['tree'] === []) {
            throw new EmptySourceTreeException($version);
        }

        $entries = $client->filterDocEntries($tree['tree'], $project->docs_path);

        // A truncated tree (GitHub caps very large recursive listings) is
        // missing entries that still exist at the source — don't prune
        // documents just because they fell outside the listing.
        if (! ($tree['truncated'] ?? false)) {
            $this->pruneMissing($version, $entries->pluck('path'));
        }

        $this->upsertChanged($version, $client, $entries, $tree['sha']);

        $version->update([
            'last_synced_at' => now(),
            'last_synced_sha' => $tree['sha'],
        ]);
    }

    /**
     * @param  Collection<int, string>  $remotePaths
     */
    private function pruneMissing(Version $version, Collection $remotePaths): void
    {
        if (! config('docs.sync.prune_missing')) {
            return;
        }

        Document::deleteMany(
            $version->documents()->whereNotIn('source_path', $remotePaths)->get(),
        );
    }

    /**
     * Files are read at $sha, the commit GitHub resolved the ref to, rather
     * than at the ref itself: raw.githubusercontent.com caches a branch for a
     * few minutes, so right after a push it can still serve the old content,
     * which would then be stored under the new blob sha and never corrected.
     *
     * A file that can't be stored doesn't keep the ones after it from
     * syncing; the first failure is thrown at the end.
     *
     * @param  Collection<int, array{path: string, sha: string}>  $entries
     *
     * @throws DocumentSyncException
     */
    private function upsertChanged(Version $version, DocsClient $client, Collection $entries, string $sha): void
    {
        $project = $version->project;
        $stored = $version->documents()->toBase()->get(['source_path', 'slug', 'blob_sha']);
        $storedShas = $stored->pluck('blob_sha', 'source_path');
        $slugOwners = $stored->pluck('source_path', 'slug');

        // Shallowest files first, so on a slug clash `docs/intro.md` keeps
        // `intro` and `docs/guides/intro.md` is the one that falls back.
        $entries = $entries->sortBy([
            fn (array $a, array $b): int => substr_count($a['path'], '/') <=> substr_count($b['path'], '/'),
            fn (array $a, array $b): int => $a['path'] <=> $b['path'],
        ]);

        $failure = null;

        foreach ($entries as $entry) {
            if ($storedShas->get($entry['path']) === $entry['sha']) {
                continue;
            }

            try {
                $this->upsertDocument($version, $client, $entry, $sha, $slugOwners);
            } catch (RuntimeException $e) {
                $failure ??= new DocumentSyncException($version, $entry['path'], $e);
            }
        }

        if ($failure !== null) {
            throw $failure;
        }
    }

    /**
     * @param  array{path: string, sha: string}  $entry
     * @param  Collection<string, string>  $slugOwners
     */
    private function upsertDocument(Version $version, DocsClient $client, array $entry, string $sha, Collection $slugOwners): void
    {
        $project = $version->project;

        $raw = $client->fetchRawContent($project->sourceLocation(), $sha, $entry['path']);
        $parsed = $this->parser->parse($raw);
        $stem = Str::of($entry['path'])->afterLast('/')->beforeLast('.md');

        $frontMatter = $parsed->frontMatter;

        $slug = $this->uniqueSlug(
            $slugOwners,
            $entry['path'],
            $this->resolveSlug($frontMatter['slug'] ?? null, $stem->toString()),
            $this->pathSlug($entry['path'], $project->docs_path),
        );

        $version->documents()->updateOrCreate(
            ['source_path' => $entry['path']],
            [
                'slug' => $slug,
                'title' => $this->frontMatterText($frontMatter, 'title') ?? $stem->headline()->toString(),
                'body' => $parsed->markdown,
                'order' => is_numeric($frontMatter['order'] ?? null) ? (int) $frontMatter['order'] : 0,
                'section' => $this->frontMatterText($frontMatter, 'section'),
                'blob_sha' => $entry['sha'],
                'searchable' => $this->frontMatterBoolean($frontMatter, 'searchable') ?? true,
                'seo' => $this->frontMatterArray($frontMatter, 'seo'),
            ],
        );

        if ($entry['path'] === $project->indexDocumentPath()) {
            $project->update(['metadata' => $this->frontMatterArray($frontMatter, 'metadata')]);
        }
    }

    /**
     * A front matter value as clean text, or null if it's blank or not a
     * scalar. YAML types bare values, so `title: 2024` arrives as an int —
     * cast it rather than fail the sync. A folded/literal scalar can carry
     * stray newlines or runs of spaces, so squish it before it's stored and
     * every consumer (page <title>, nav, search index) sees clean text.
     *
     * @param  array<string, mixed>  $frontMatter
     */
    private function frontMatterText(array $frontMatter, string $key): ?string
    {
        $value = $frontMatter[$key] ?? null;

        if (! is_scalar($value) || is_bool($value) || blank($value)) {
            return null;
        }

        return TextNormalizer::normalize((string) $value);
    }

    /**
     * A front matter flag, or null if it's missing or unrecognised. YAML 1.2
     * only types `true`/`false` as booleans, so `searchable: no` arrives as
     * the string "no" — which a plain boolean cast would store as true.
     *
     * @param  array<string, mixed>  $frontMatter
     */
    private function frontMatterBoolean(array $frontMatter, string $key): ?bool
    {
        $value = $frontMatter[$key] ?? null;

        if (! is_scalar($value)) {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }

    /**
     * A front matter mapping, or null if it's missing or not a mapping —
     * a scalar would be stored fine but break the AsArrayObject cast on read.
     *
     * @param  array<string, mixed>  $frontMatter
     * @return array<array-key, mixed>|null
     */
    private function frontMatterArray(array $frontMatter, string $key): ?array
    {
        $value = $frontMatter[$key] ?? null;

        return is_array($value) ? $value : null;
    }

    /**
     * $slug, unless another file of this version already holds it — two
     * `intro.md` files in different subfolders would otherwise both claim
     * `intro` and fail the version's sync on the unique index every run.
     * The later file falls back to its path-derived slug ($fallback), then
     * to that with a numeric suffix. $slugOwners (slug => source path) is
     * updated to reflect the slug handed out.
     *
     * @param  Collection<string, string>  $slugOwners
     */
    private function uniqueSlug(Collection $slugOwners, string $path, string $slug, string $fallback): string
    {
        $isTaken = fn (string $candidate): bool => ! in_array($slugOwners->get($candidate), [null, $path], true);

        $candidate = $isTaken($slug) ? $fallback : $slug;

        for ($suffix = 2; $isTaken($candidate); $suffix++) {
            $candidate = "{$fallback}-{$suffix}";
        }

        $previous = $slugOwners->search($path, strict: true);

        if ($previous !== false) {
            $slugOwners->forget($previous);
        }

        $slugOwners->put($candidate, $path);

        return $candidate;
    }

    /**
     * A slug from the file's path within the docs folder, e.g.
     * `docs/guides/intro.md` becomes `guides-intro`.
     */
    private function pathSlug(string $path, string $docsPath): string
    {
        return Str::of($path)
            ->after(Str::finish($docsPath, '/'))
            ->beforeLast('.md')
            ->replace('/', '-')
            ->toString();
    }

    /**
     * Front matter slugs are often written as site paths for a static site
     * generator — Docusaurus uses `slug: /` for the docs root — so trim
     * the slashes, and fall back to the file name when nothing is left.
     */
    private function resolveSlug(mixed $slug, string $fileName): string
    {
        $slug = is_scalar($slug) ? trim((string) $slug, '/') : '';

        return $slug !== '' ? $slug : $fileName;
    }
}
