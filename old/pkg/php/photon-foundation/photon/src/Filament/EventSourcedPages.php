<?php

declare(strict_types=1);

namespace Init\Photon\Filament;

use Init\Photon\Filament\Audit\HistoryTab;
use Illuminate\Support\Str;

final readonly class EventSourcedPages
{
    private function __construct(
        public ?string $listPage,
        public ?string $createPage,
        public string $editPage,
        public ?string $singletonRecord,
        public ?string $historyPage,
    ) {}

    /**
     * @param  class-string  $list
     * @param  class-string|null  $create
     * @param  class-string  $edit
     * @param  class-string<HistoryTab>|null  $history
     */
    public static function record(
        string $list,
        ?string $create,
        string $edit,
        ?string $history = null,
    ): self {
        return new self(
            listPage: $list,
            createPage: $create,
            editPage: $edit,
            singletonRecord: null,
            historyPage: $history,
        );
    }

    /**
     * @param  class-string  $edit
     * @param  class-string<HistoryTab>|null  $history
     */
    public static function singleton(
        string $edit,
        string $record,
        ?string $history = null,
    ): self {
        return new self(
            listPage: null,
            createPage: null,
            editPage: $edit,
            singletonRecord: $record,
            historyPage: $history,
        );
    }

    public function isSingleton(): bool
    {
        return $this->singletonRecord !== null;
    }

    /**
     * @param  class-string<EventSourcedResource>  $resourceClass
     * @return class-string<HistoryTab>
     */
    public function historyPageClass(string $resourceClass): string
    {
        if (is_string($this->historyPage)) {
            return $this->historyPage;
        }

        $basename = Str::of(class_basename($resourceClass))
            ->replaceMatches('/[^A-Za-z0-9]+/', '')
            ->value();
        $hash = substr(md5($resourceClass), 0, 8);
        $class = sprintf('Init\\Photon\\Filament\\Audit\\Generated\\%sHistoryTab%s', $basename, $hash);

        if (! class_exists($class, false)) {
            $resourceLiteral = var_export($resourceClass, true);
            $className = class_basename(str_replace('\\', '/', $class));
            $namespace = Str::beforeLast($class, '\\');

            eval("
namespace {$namespace};

final class {$className} extends \\Init\\Photon\\Filament\\Audit\\HistoryTab
{
    protected static string \$resource = {$resourceLiteral};
}
");
        }

        /** @var class-string<HistoryTab> $class */
        return $class;
    }
}
