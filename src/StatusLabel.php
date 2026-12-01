<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\WordPress;

/**
 * Status badge and accessibility hint shared by the media box and the overview.
 */
final class StatusLabel
{
    public static function badge(int $id): string
    {
        $status = Flipbooks::status($id);
        $state = match (true) {
            $status->isOutdated(Flipbooks::fingerprint($id)) => 'outdated',
            $status->state === Status::PROCESSING && $status->isStale(time(), Flipbooks::staleAfter()) => 'interrupted',
            default => $status->state,
        };

        [$label, $color] = match ($state) {
            Status::READY => [__('Ready', 'mindtwo-flipbook'), '#17692f'],
            Status::PROCESSING => [sprintf(
                /* translators: 1: current page, 2: number of pages */
                __('Processing … page %1$d of %2$s', 'mindtwo-flipbook'),
                $status->progress,
                $status->total !== null ? (string) $status->total : '…',
            ), '#7a5300'],
            Status::QUEUED => [__('Queued', 'mindtwo-flipbook'), '#7a5300'],
            'outdated' => [__('File changed, updating', 'mindtwo-flipbook'), '#7a5300'],
            'interrupted' => [__('Interrupted, restarts on the next page view or with "Regenerate"', 'mindtwo-flipbook'), '#7a5300'],
            Status::FAILED => [__('Failed', 'mindtwo-flipbook'), '#8a1c1c'],
            default => [__('Not created yet', 'mindtwo-flipbook'), '#50575e'],
        };

        $html = '<strong style="color:'.esc_attr($color).'">'.esc_html($label).'</strong>';

        if ($status->state === Status::FAILED && $status->error !== null) {
            $html .= '<br><span style="color:#8a1c1c">'.esc_html($status->error).'</span>';
        }

        return $html;
    }

    public static function accessibility(int $id): string
    {
        return match (Flipbooks::status($id)->tagged) {
            true => esc_html__('Tagged PDF', 'mindtwo-flipbook'),
            false => esc_html__('Not tagged', 'mindtwo-flipbook').'<br><span class="description">'.esc_html__('Export as PDF/UA for full accessibility.', 'mindtwo-flipbook').'</span>',
            default => '–',
        };
    }
}
