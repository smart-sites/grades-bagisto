<?php

namespace GradesCom\Bagisto\Tests\Fixtures;

use Illuminate\Support\Facades\Event;

/** The parts of Bagisto's Webkul\Theme\ViewRenderEventManager the widget listener uses. */
class FakeRenderManager
{
    /** @var list<string> */
    public array $templates = [];

    /** @var array<string, mixed> */
    public array $params = [];

    private string $eventName = '';

    public static function fire(string $event): self
    {
        $manager = new self();
        $manager->eventName = $event;
        Event::dispatch($event, $manager);

        return $manager;
    }

    public function getEventName(): string
    {
        return $this->eventName;
    }

    /** @param array<string, mixed> $params */
    public function addTemplate(string $template, array $params = []): void
    {
        $this->templates[] = $template;
        $this->params = array_merge($this->params, $params);
    }

    public function render(): string
    {
        $html = '';

        foreach ($this->templates as $template) {
            $html .= view($template, $this->params)->render();
        }

        return $html;
    }
}
