<?php

namespace App\Domain\Marketing\Seo;

use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;

/**
 * Search and answer-engine metadata for the current page, written into the server-rendered
 * <head> by app.blade.php (SEO and AEO standard): description, canonical URL, robots, social
 * cards and JSON-LD structured data.
 *
 * Pages are `noindex` unless a controller marks them indexable, so forms, results, sign-in and
 * back-office pages never reach search results by accident.
 */
class Seo
{
    private ?string $title = null;

    private ?string $description = null;

    private bool $indexable = false;

    private ?string $canonicalPath = null;

    private string $type = 'website';

    private ?string $modified = null;

    /** @var list<array<string, mixed>> */
    private array $graph = [];

    /** Share image (absolute URL), shown large in link previews. */
    private ?string $image = null;

    public function __construct(
        private readonly Request $request,
        private readonly SiteIdentity $identity,
    ) {}

    /**
     * @param  array{title?: string, description?: string, indexable?: bool, canonical?: string, type?: string, modified?: string, image?: string|null}  $meta
     */
    public function set(array $meta): self
    {
        $this->title = $meta['title'] ?? $this->title;
        $this->description = $meta['description'] ?? $this->description;
        $this->indexable = $meta['indexable'] ?? $this->indexable;
        $this->canonicalPath = $meta['canonical'] ?? $this->canonicalPath;
        $this->type = $meta['type'] ?? $this->type;
        $this->modified = $meta['modified'] ?? $this->modified;
        $this->image = $meta['image'] ?? $this->image;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $node
     */
    public function addSchema(array $node): self
    {
        $this->graph[] = $node;

        return $this;
    }

    /**
     * @param  list<array{question: string, answer: string}>  $faqs
     */
    public function addFaqs(array $faqs): self
    {
        if ($faqs === []) {
            return $this;
        }

        return $this->addSchema([
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn (array $f) => [
                '@type' => 'Question',
                'name' => $f['question'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['answer']],
            ], $faqs),
        ]);
    }

    /**
     * @param  list<array{name: string, path: string}>  $crumbs
     */
    public function addBreadcrumbs(array $crumbs): self
    {
        return $this->addSchema([
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn (array $c, int $i) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $c['name'],
                'item' => $this->url($c['path']),
            ], $crumbs, array_keys($crumbs)),
        ]);
    }

    public function isIndexable(): bool
    {
        return $this->indexable;
    }

    public function url(string $path): string
    {
        return rtrim($this->request->getSchemeAndHttpHost(), '/').'/'.ltrim($path, '/');
    }

    /** Everything for <head>, escaped. */
    public function tags(): HtmlString
    {
        $site = $this->identity->name();
        // A full address is kept as it is: a listing whose main address is the agency's own website (Sprint 13.4).
        $path = $this->canonicalPath ?? $this->request->path();
        $canonical = str_starts_with($path, 'https://') ? $path : $this->url($path);
        $title = $this->title !== null ? "{$this->title} · {$site}" : $site;
        $e = fn (string $v): string => e($v);

        $tags = [];
        if ($this->description !== null) {
            $tags[] = '<meta name="description" content="'.e($this->description).'">';
        }
        $tags[] = '<meta name="robots" content="'.($this->indexable ? 'index, follow, max-image-preview:large' : 'noindex, nofollow').'">';

        if ($this->indexable) {
            $tags[] = '<link rel="canonical" href="'.$e($canonical).'">';
            $tags[] = '<meta property="og:type" content="'.$e($this->type).'">';
            $tags[] = '<meta property="og:site_name" content="'.$e($site).'">';
            $tags[] = '<meta property="og:title" content="'.$e($title).'">';
            $tags[] = '<meta property="og:url" content="'.$e($canonical).'">';
            $tags[] = '<meta property="og:locale" content="en_AU">';
            $image = $this->image;
            $tags[] = '<meta name="twitter:card" content="'.($image !== null ? 'summary_large_image' : 'summary').'">';
            if ($image !== null) {
                $tags[] = '<meta property="og:image" content="'.$e($image).'">';
            }
            $tags[] = '<meta name="twitter:title" content="'.$e($title).'">';
            $description = $this->description;
            if ($description !== null) {
                $tags[] = '<meta property="og:description" content="'.$e($description).'">';
                $tags[] = '<meta name="twitter:description" content="'.$e($description).'">';
            }
            $modified = $this->modified;
            if ($modified !== null) {
                $tags[] = '<meta property="article:modified_time" content="'.$e($modified).'">';
            }

            $graph = [...$this->identity->schema($this->url('/')), ...$this->graph];
            $json = json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?: '{}';
            $tags[] = '<script type="application/ld+json">'.$json.'</script>';
        }

        return new HtmlString(implode("\n        ", $tags));
    }
}
