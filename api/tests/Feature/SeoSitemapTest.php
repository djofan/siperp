<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['sip', 'lazsip', 'sarsip', 'academy'] as $slug) {
        DB::table('modules')->insert(['id' => 'seo-'.$slug, 'slug' => $slug, 'name' => $slug, 'is_active' => true]);
    }
});

it('lists only published content without private recipient records or draft previews', function () {
    foreach (['published', 'draft'] as $status) {
        DB::table('lazsip_articles')->insert(['id' => 'article-'.$status, 'title' => 'Zakat', 'content' => 'Panduan zakat', 'status' => $status]);
    }
    foreach ([['public-news', 'berita', 'published'], ['preview-demo', 'berita', 'published'], ['draft-news', 'berita', 'draft'], ['private-recipient', 'penerima-manfaat', 'published'], ['public-campaign', 'campaign', 'completed']] as [$id, $kind, $status]) {
        DB::table('sarsip_entries')->insert(['id' => $id, 'kind' => $kind, 'title' => 'Judul', 'description' => 'Isi', 'status' => $status, 'updated_at' => '2026-12-01 12:00:00']);
    }
    $response = $this->getJson('/api/v1/seo/sitemap')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')->assertJsonPath('total', 3);
    $paths = collect($response->json('data'))->pluck('path')->all();
    expect($paths)->toBe(['/lazsip/artikel/article-published', '/sarsip/berita/public-news', '/sarsip/campaign/public-campaign']);
    expect(array_keys($response->json('data.0')))->toBe(['path', 'lastModified']);
    expect($response->json('data.1.lastModified'))->not->toBeNull();
    DB::table('modules')->where('slug', 'sarsip')->update(['is_active' => false]);
    $this->getJson('/api/v1/seo/sitemap')->assertOk()->assertJsonPath('total', 1);
});

it('marks public and rejected API responses noindex without changing authentication or error responses', function () {
    $this->getJson('/api/v1/auth/me')->assertUnauthorized()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
    $this->getJson('/api/v1/seo/sitemap?per_page=1001')->assertUnprocessable()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
    $this->getJson('/api/v1/does-not-exist-for-seo-test')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
});

it('paginates across content sources without dropping or repeating URLs', function () {
    DB::table('lazsip_news')->insert(['id' => 'news', 'title' => 'Berita', 'content' => 'Isi', 'status' => 'published']);
    DB::table('lazsip_articles')->insert(['id' => 'artikel & zakat', 'title' => 'Zakat', 'content' => 'Isi', 'status' => 'published']);
    $first = $this->getJson('/api/v1/seo/sitemap?per_page=1&page=1')->assertOk()->assertJsonPath('last_page', 2)->json('data.0.path');
    $second = $this->getJson('/api/v1/seo/sitemap?per_page=1&page=2')->assertOk()->json('data.0.path');
    expect($first)->toBe('/lazsip/berita/news')->and($second)->toBe('/lazsip/artikel/artikel%20%26%20zakat');
    $this->getJson('/api/v1/seo/sitemap?per_page=1&page=3')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/seo/sitemap?per_page=1001')->assertUnprocessable();
    $this->getJson('/api/v1/seo/sitemap?page=0')->assertUnprocessable();
});

it('excludes simulated and unpublished Academy courses', function () {
    DB::table('academy_cohorts')->insert(['id' => 'private-cohort', 'title' => 'Angkatan internal']);
    foreach ([['visible', true, false], ['simulation', true, true], ['draft', false, false]] as [$id, $published, $simulation]) {
        DB::table('zakat_academy_courses')->insert(['id' => $id, 'slug' => $id, 'title' => 'Kelas', 'short_description' => 'Isi', 'is_published' => $published, 'is_simulation' => $simulation]);
    }
    DB::table('zakat_academy_courses')->insert(['id' => 'cohort-course', 'slug' => 'cohort-course', 'title' => 'Kelas angkatan', 'short_description' => 'Isi', 'is_published' => true, 'cohort_id' => 'private-cohort']);
    $this->getJson('/api/v1/seo/sitemap')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.path', '/academy/program/visible');
});
