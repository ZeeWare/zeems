<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Blocks\InvalidBlock;
use App\Blocks\RenderContext;

/**
 * A YouTube or Vimeo video. Nothing loads from the video service until the
 * visitor presses play: faster pages, and no third-party cookies or tracking
 * before the visitor asks for the video.
 */
class EmbedBlock extends Block
{
    public function type(): string
    {
        return 'embed';
    }

    public function label(): string
    {
        return __('admin.blocks.embed.label');
    }

    public function icon(): string
    {
        return '▶';
    }

    public function fields(): array
    {
        return [
            ['name' => 'url', 'kind' => 'url', 'label' => __('admin.blocks.embed.url'),
                'placeholder' => 'https://www.youtube.com/watch?v=…', 'hint' => __('admin.blocks.embed.url_hint')],
            ['name' => 'title', 'kind' => 'text', 'label' => __('admin.blocks.embed.title'),
                'hint' => __('admin.blocks.embed.title_hint'), 'max' => 255],
        ];
    }

    public function sanitize(array $data): array
    {
        $data = parent::sanitize($data);

        if ($data['url'] !== '' && ! self::video($data['url'])) {
            throw new InvalidBlock(__('admin.blocks.embed.unsupported'));
        }

        return $data;
    }

    public function isEmpty(array $data): bool
    {
        return self::video($data['url']) === null;
    }

    public function viewData(array $data, RenderContext $context): array
    {
        $context->flag('embed');

        return self::video($data['url']) + ['title' => $data['title'] ?: __('front.embed.video')];
    }

    public function text(array $data): string
    {
        return $data['title'];
    }

    /**
     * The provider, its privacy-friendly player address, and a link to the
     * video, or null if the address is not a YouTube or Vimeo video.
     *
     * @return array{provider: string, src: string, link: string}|null
     */
    public static function video(string $url): ?array
    {
        $parts = parse_url($url);
        $host = preg_replace('/^(www\.|m\.)/', '', strtolower($parts['host'] ?? ''));
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);

        $youtube = match (true) {
            $host === 'youtu.be' => ltrim($path, '/'),
            $host === 'youtube.com' && $path === '/watch' => (string) ($query['v'] ?? ''),
            $host === 'youtube.com' && preg_match('~^/(shorts|embed|live)/([^/]+)~', $path, $m) === 1 => $m[2],
            default => null,
        };

        if ($youtube !== null && preg_match('/^[A-Za-z0-9_-]{11}$/', $youtube)) {
            return [
                'provider' => 'YouTube',
                'src' => 'https://www.youtube-nocookie.com/embed/'.$youtube.'?autoplay=1',
                'link' => 'https://www.youtube.com/watch?v='.$youtube,
            ];
        }

        if ($host === 'vimeo.com' && preg_match('~^/(\d{1,12})/?$~', $path, $m)) {
            return [
                'provider' => 'Vimeo',
                'src' => 'https://player.vimeo.com/video/'.$m[1].'?dnt=1&autoplay=1',
                'link' => 'https://vimeo.com/'.$m[1],
            ];
        }

        return null;
    }
}
