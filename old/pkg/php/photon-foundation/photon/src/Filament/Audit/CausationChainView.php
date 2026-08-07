<?php

declare(strict_types=1);

namespace Init\Photon\Filament\Audit;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;

final class CausationChainView implements Htmlable
{
    /**
     * @param  array<string, mixed>  $inspection
     */
    private function __construct(
        private readonly array $inspection,
    ) {}

    /**
     * @param  array<string, mixed>  $inspection
     */
    public static function make(array $inspection): self
    {
        return new self($inspection);
    }

    /**
     * @return array<string, mixed>
     */
    public function inspection(): array
    {
        return $this->inspection;
    }

    public function render(): View
    {
        return view()->file(__DIR__.'/../../../resources/views/filament/audit/causation-chain.blade.php', [
            'view' => $this,
            'inspection' => $this->inspection(),
        ]);
    }

    public function toHtml(): string
    {
        return $this->render()->render();
    }

    public function toHtmlString(): HtmlString
    {
        return new HtmlString($this->toHtml());
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     */
    public function treeHtml(array $nodes): HtmlString
    {
        $html = '';

        foreach ($nodes as $node) {
            $html .= view()->file(__DIR__.'/../../../resources/views/filament/audit/_causation-chain-node.blade.php', [
                'view' => $this,
                'node' => $node,
            ])->render();
        }

        return new HtmlString($html);
    }
}
