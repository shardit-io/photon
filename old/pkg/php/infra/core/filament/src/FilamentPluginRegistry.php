<?php

namespace Init\Core\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;

/**
 *    use Init\Core\Filament\FilamentPluginRegistry;
 * 
 *    public function packageRegistered(): void
 *    {
 *        FilamentPluginRegistry::registerPlugin(YourPlugin::make());
 *    }
 */
class FilamentPluginRegistry
{
    /**
     * Registered Filament plugins
     *
     * @var array<string, Plugin[]>
     */
    protected static array $plugins = [];

    /**
     * Register a Filament plugin
     *
     * @param Plugin $plugin
     * @return void
     */
    public static function registerPlugin(Plugin $plugin, string $panel = "admin"): void
    {
        if (!isset(static::$plugins[$panel])) {
            static::$plugins[$panel] = [];
        }

        static::$plugins[$panel][] = $plugin;
    }

    /**
     * Register multiple Filament plugins
     *
     * @param array<Plugin> $plugins
     * @return void
     */
    public static function registerPlugins(array $plugins, ?string $panel = null): void
    {
        foreach ($plugins as $plugin) {
            static::registerPlugin($plugin, $panel);
        }
    }

    /**
     * Get all registered Filament plugins
     *
     * @return array<string, Plugin[]>
     */
    public static function getPlugins(): array
    {
        return static::$plugins;
    }

    /**
     * Get all registered Filament plugins
     *
     * @return array<string, Plugin[]>
     */
    public static function getPanelPlugins(string $panel): array
    {
        return static::$plugins[$panel] ?? [];
    }

    public static function applyPlugins(Panel $panel): void
    {
        foreach (static::$plugins[$panel->getId()] ?? [] as $plugin) {
            $panel->plugin($plugin);
        }
    }

    /**
     * Clear all registered plugins (useful for testing)
     *
     * @return void
     */
    public static function clearPlugins(): void
    {
        static::$plugins = [];
    }
}
