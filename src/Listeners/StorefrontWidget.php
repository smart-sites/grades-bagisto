<?php

namespace GradesCom\Bagisto\Listeners;

use GradesCom\Bagisto\Support\Settings;
use GradesCom\GradesReviewsLaravel\WidgetCode;

/**
 * Adds the Grades.com reviews widget to Bagisto's storefront through its view render events.
 *
 * The widget element goes where the store owner chose (inside the Vue app, marked v-pre); the loader
 * script goes once at "bagisto.shop.layout.body.after", outside the Vue app, because Vue drops script
 * tags inside its template. The loader starts widgets that Vue adds later on its own.
 */
class StorefrontWidget
{
    public const PLACEMENTS = [
        'product_description' => 'bagisto.shop.products.view.description.after',
        'product_page'        => 'bagisto.shop.products.view.after',
        'all_pages'           => 'bagisto.shop.layout.content.after',
    ];

    public const LOADER_EVENT = 'bagisto.shop.layout.body.after';

    public function __construct(private readonly Settings $settings)
    {
    }

    /**
     * @param object $manager Bagisto's Webkul\Theme\ViewRenderEventManager
     */
    public function element(object $manager): void
    {
        $wanted = self::PLACEMENTS[$this->settings->widgetPlacement()] ?? null;

        if ($wanted === null || $wanted !== (string) $manager->getEventName()) {
            return;
        }

        $html = $this->html();

        if ($html !== '') {
            $manager->addTemplate('grades::shop.widget', ['gradesWidgetHtml' => $html]);
        }
    }

    /**
     * @param object $manager Bagisto's Webkul\Theme\ViewRenderEventManager
     */
    public function loader(object $manager): void
    {
        if ($this->html() !== '') {
            $manager->addTemplate('grades::shop.loader', ['gradesLoaderUrl' => WidgetCode::LOADER_URL]);
        }
    }

    /** The widget element, or an empty string when the widget is off or the code has no valid widget. */
    public function html(): string
    {
        try {
            if (!$this->settings->widgetEnabled()) {
                return '';
            }

            $element = WidgetCode::render(WidgetCode::parse($this->settings->widgetCode()));
        } catch (\Throwable $e) {
            report($e);

            return '';
        }

        // v-pre: Vue leaves the element as it is; the loader fills it in.
        return $element === '' ? '' : preg_replace('/^<(div|span) /', '<$1 v-pre ', $element);
    }
}
