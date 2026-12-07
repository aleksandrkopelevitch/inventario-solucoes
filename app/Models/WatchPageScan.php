<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The watch's last reading of one page. */
class WatchPageScan extends Model
{
    public $timestamps = false;

    protected $fillable = ['documentation_page_id', 'content_hash', 'items', 'rejections', 'error', 'scanned_at'];

    protected function casts(): array
    {
        return ['rejections' => 'array', 'scanned_at' => 'datetime'];
    }

    /** What has to change for a page to be read again: its title counts, since it can retire a page. */
    public static function hashOf(DocumentationPage $page): string
    {
        return md5($page->title . "\0" . $page->documentation);
    }

    /** @return BelongsTo<DocumentationPage, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(DocumentationPage::class, 'documentation_page_id');
    }
}
