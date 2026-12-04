<?php

declare(strict_types=1);

namespace DbCms\Modules\Blog\Capabilities;

use DbCms\Core\Capabilities\Tools\AbstractCapabilityTool;
use DbCms\Core\Services\Cms\PageCacheService;
use DbCms\Modules\Blog\Models\Post;
use DbCms\Modules\Blog\Models\Tag;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class UpdatePostTags extends AbstractCapabilityTool
{
    public function name(): string
    {
        return 'cms_blog_post_tags_update';
    }

    public function description(): string
    {
        return 'Set the public tags of a published Blog post. The reviewed operation replaces its entire tag list.';
    }

    public function properties(): array
    {
        return [
            'id' => ['type' => 'integer', 'description' => 'ID of the published post'],
            'tags' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Complete list of tag names. An empty list clears the tags.'],
        ];
    }

    public function required(): array
    {
        return ['id', 'tags'];
    }

    public function permission(): string
    {
        return 'manage:posts';
    }

    public function ability(): string
    {
        return self::ABILITY_WRITE;
    }

    public function handle(array $args): array
    {
        $input = Validator::make($args, ['id' => 'required|integer|min:1', 'tags' => 'present|array|list|max:24', 'tags.*' => 'required|string|max:80'])->validate();
        $tags = [];
        foreach ($input['tags'] as $name) {
            $name = Str::squish($name);
            $slug = Str::slug($name);
            if ($slug === '') {
                throw ValidationException::withMessages(['tags' => 'Cada etiqueta debe tener un nombre válido.']);
            }
            $tags[$slug] ??= $name;
        }

        return DB::transaction(function () use ($input, $tags): array {
            $post = Post::published()->whereKey($input['id'])->lockForUpdate()->firstOrFail();
            $ids = [];
            foreach ($tags as $slug => $name) {
                $ids[] = Tag::query()->firstOrCreate(['slug' => $slug], ['name' => $name])->getKey();
            }
            $changes = $post->tags()->sync($ids);
            if ($changes['attached'] !== [] || $changes['detached'] !== []) {
                DB::afterCommit(static fn () => app(PageCacheService::class)->invalidate());
            }

            return [
                'id' => $post->getKey(),
                'tags' => $post->tags()->orderBy('name')->get(['tags.id', 'name', 'slug'])->map->only(['id', 'name', 'slug'])->all(),
            ];
        });
    }
}
