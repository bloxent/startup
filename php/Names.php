<?php

declare(strict_types=1);

namespace Startup;

use Pterodactyl\Models\Server;

/** Every name that can stand in a command as {{NAME}}: the panel's own, those of the egg, and those a person made here. */
final class Names
{
    /** What Wings gives every server. */
    public const array PANEL = ['SERVER_MEMORY', 'SERVER_IP', 'SERVER_PORT', 'TZ', 'STARTUP', 'P_SERVER_LOCATION', 'P_SERVER_UUID', 'P_SERVER_ALLOCATION_LIMIT'];

    /** Set by the images themselves. */
    private const array IMAGE = ['INTERNAL_IP', 'HOME', 'USER', 'PATH', 'PWD', 'HOSTNAME', 'LANG', 'JAVA_HOME'];

    /** @param array<string, array{kind: string, value: string|null, visible: bool, editable: bool, rules: string, name: string}> $all */
    private function __construct(public readonly array $all) {}

    public static function of(Server $server): self
    {
        $server->loadMissing('allocation');
        $one = fn (string $kind, ?string $value, bool $visible = true, bool $editable = false, string $rules = '', string $name = ''): array => compact('kind', 'value', 'visible', 'editable', 'rules', 'name');
        $all = [
            'SERVER_MEMORY' => $one('panel', (string) $server->memory),
            'SERVER_IP' => $one('panel', (string) $server->allocation?->ip),
            'SERVER_PORT' => $one('panel', (string) $server->allocation?->port),
        ];
        foreach ($server->resolvedVariables() as $variable) {
            $all[$variable->env_variable] ??= $one('egg', (string) ($variable->server_value ?? $variable->default_value), (bool) $variable->user_viewable, (bool) $variable->user_editable, (string) $variable->rules, (string) $variable->name);
        }
        foreach (Own::of($server) as $name => $own) {
            // A name the egg took later is the egg's: the panel's own word counts more.
            $all[$name] ??= $one('own', $own['value'], ! $own['secret'], true);
        }

        return new self($all);
    }

    /** @return list<string> the names in a text, also written as ${NAME} or $NAME */
    public static function in(string $text): array
    {
        preg_match_all('/\{\{\s*([\w.]+)\s*\}\}|\$\{(\w+)[^}]*\}|\$([A-Za-z_]\w*)/', $text, $found, PREG_SET_ORDER);

        return array_values(array_unique(array_map(fn (array $one): string => $one[3] ?? '' ?: $one[2] ?? '' ?: $one[1], $found)));
    }

    /** Known to the server, whether from here or from its image. */
    public function known(string $name): bool
    {
        return isset($this->all[$name]) || in_array($name, self::PANEL, true) || in_array($name, self::IMAGE, true);
    }

    public function hides(string $text): bool
    {
        return array_any(self::in($text), fn (string $name): bool => isset($this->all[$name]) && ! $this->all[$name]['visible']);
    }

    /**
     * With the values in it. What the egg hides, or this person may not see, stands there as [hidden].
     */
    public function fill(string $text, bool $all = false): string
    {
        return (string) preg_replace_callback('/\{\{(\w+)\}\}|\$\{(\w+)\}/', function (array $one) use ($all): string {
            $is = $this->all[($one[1] ?? '') ?: $one[2]] ?? null;

            return match (true) {
                $is === null => $one[0], ! $all && ! $is['visible'] => '[hidden]', default => (string) $is['value'],
            };
        }, $text);
    }

    /**
     * Whether a person may put this name where it did not stand before. A variable of the egg only when its rules let nothing in but one plain
     * word: some images read the command twice, and a value like $(…) would then be run.
     */
    public function plain(string $name): bool
    {
        $is = $this->all[$name] ?? null;
        if ($is === null || ! $is['visible']) {
            return false;
        }
        if ($is['kind'] !== 'egg') {
            return $is['kind'] === 'panel' || Safe::value((string) $is['value']);
        }
        $rules = explode('|', $is['rules']);
        foreach ($rules as $rule) {
            if (in_array($rule, ['numeric', 'integer', 'int', 'boolean', 'bool', 'alpha_dash:ascii', 'alpha_num:ascii', 'alpha:ascii'], true) || preg_match('/^(?:digits|digits_between):/', $rule) === 1) {
                return true;
            }
            if (str_starts_with($rule, 'in:')) {
                return array_all(explode(',', substr($rule, 3)), fn (string $one): bool => $one === '' || Safe::value(trim($one, '"')));
            }
        }

        return false;
    }
}
