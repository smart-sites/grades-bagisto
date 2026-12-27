<?php

namespace GradesCom\Bagisto\Tests;

use GradesCom\Bagisto\Support\Settings;
use GradesCom\Bagisto\Tests\Fixtures\FakeRenderManager;

class StorefrontWidgetTest extends TestCase
{
    private const CODE = '<div data-grades-widget="carousel" data-key="gk_pub_demo" onclick="steal()"></div><script src="https://example.com/evil.js"></script>';

    public function testNothingIsAddedWhileTheWidgetIsOff(): void
    {
        $this->setConfig(Settings::WIDGET_CODE, self::CODE);

        $this->assertSame([], FakeRenderManager::fire('bagisto.shop.products.view.description.after')->templates);
        $this->assertSame([], FakeRenderManager::fire('bagisto.shop.layout.body.after')->templates);
    }

    public function testTheWidgetGoesOnlyWhereTheOwnerChose(): void
    {
        $this->setConfig(Settings::WIDGET_ENABLED, '1');
        $this->setConfig(Settings::WIDGET_CODE, self::CODE);

        $html = FakeRenderManager::fire('bagisto.shop.products.view.description.after')->render();
        $this->assertStringContainsString('<div v-pre class="grades-widget" data-grades-widget="carousel" data-key="gk_pub_demo"></div>', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('evil', $html);
        $this->assertStringNotContainsString('<script', $html);

        $this->assertSame([], FakeRenderManager::fire('bagisto.shop.layout.content.after')->templates);

        $this->setConfig(Settings::WIDGET_PLACEMENT, 'all_pages');
        $this->assertSame([], FakeRenderManager::fire('bagisto.shop.products.view.description.after')->templates);
        $this->assertStringContainsString('data-grades-widget="carousel"', FakeRenderManager::fire('bagisto.shop.layout.content.after')->render());
    }

    public function testTheLoaderIsAddedOnceOutsideTheVueApp(): void
    {
        $this->setConfig(Settings::WIDGET_ENABLED, '1');
        $this->setConfig(Settings::WIDGET_CODE, self::CODE);

        $this->assertSame(
            '<script src="https://app.grades.com/embed/widget.js" defer></script>',
            trim(FakeRenderManager::fire('bagisto.shop.layout.body.after')->render())
        );
    }

    public function testCodeWithoutAWidgetShowsNothing(): void
    {
        $this->setConfig(Settings::WIDGET_ENABLED, '1');
        $this->setConfig(Settings::WIDGET_CODE, '<p>hello</p>');

        $this->assertSame([], FakeRenderManager::fire('bagisto.shop.products.view.description.after')->templates);
        $this->assertSame([], FakeRenderManager::fire('bagisto.shop.layout.body.after')->templates);
    }
}
