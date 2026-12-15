<?php

declare(strict_types=1);

namespace Pollora\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Pollora\Models\Concerns\HasTypedMeta;

/**
 * Class Post
 *
 * @property int $ID
 * @property int $post_author
 * @property \DateTime $post_date
 * @property \DateTime $post_date_gmt
 * @property string $post_content
 * @property string $post_title
 * @property string $post_excerpt
 * @property string $post_status
 * @property string $comment_status
 * @property string $ping_status
 * @property string $post_password
 * @property string $post_name
 * @property string $to_ping
 * @property string $pinged
 * @property \DateTime $post_modified
 * @property \DateTime $post_modified_gmt
 * @property string $post_content_filtered
 * @property int $post_parent
 * @property string $guid
 * @property int $menu_order
 * @property string $post_type
 * @property string $post_mime_type
 * @property int $comment_count
 * @property-read string $permalink
 * @property-read Collection<int, Model> $meta
 * @property-read Collection<int, Model> $taxonomies
 * @property-read Collection<int, Model> $comments
 * @property-read User $author
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static> published()
 * @method static \Illuminate\Database\Eloquent\Builder<static> status($status)
 * @method static \Illuminate\Database\Eloquent\Builder<static> type($type)
 * @method static \Illuminate\Database\Eloquent\Builder<static> taxonomy($taxonomy, $term)
 */
class Post extends \Pollora\Colt\Model\Post
{
    use HasTypedMeta;

    /**
     * Convert the Post instance to a WP_Post object.
     */
    public function toWpPost(): \WP_Post
    {
        return new \WP_Post((object) $this->toArray());
    }
}
