<?php

declare(strict_types=1);

namespace Startup;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;

/** One server as this extension sees it: its command in pieces, that of its egg, the names, and the rules. */
final class Place
{
    public readonly Names $names;

    public readonly Rules $rules;

    /** The command as people wrote it, with {{NAME}} for their own variables. In the panel's own row their values stand instead of them. */
    public readonly string $command;

    public readonly string $original;

    /** @var list<string> the extensions that put something before the command */
    public readonly array $fronts;

    public readonly Line $line;

    public readonly Line $first;

    /** @var list<Piece> */
    public readonly array $pieces;

    /** @var list<Piece> */
    public readonly array $firsts;

    /** What the page has to send back, so that nobody saves over what somebody else did meanwhile. */
    public readonly string $seen;

    /** @var object{template: string|null, written: string|null, original: string|null}|null */
    public readonly ?object $row;

    public function __construct(public readonly Server $server)
    {
        $server->loadMissing('egg');
        $this->names = Names::of($server);
        $this->rules = Rules::for((int) $server->egg_id);
        $this->row = DB::table('startup_servers')->where('server_id', $server->id)->first();
        $now = (string) $server->startup;
        // Our words count only as long as the panel still has what we wrote. Whoever changed it there wins.
        // What another extension put in front since then does not count for that.
        $this->command = $this->row?->template !== null && Front::bare((string) $this->row->written) === Front::bare($now) ? Front::text(Front::split($now)[0]).Front::bare($this->row->template) : $now;
        [$this->fronts, $bare] = Front::split($this->command);
        $this->original = (string) $server->egg?->startup;
        $this->line = Line::read($bare);
        $this->first = Line::read(Front::bare($this->original));
        $this->pieces = $this->pieces($this->line);
        $this->firsts = $this->pieces($this->first);
        $this->seen = sha1(implode("\0", [$now, $this->command, $server->image, $this->original, (string) $server->egg_id]));
    }

    /** @return list<Piece> */
    public function pieces(Line $line): array
    {
        return $line->family === null ? [] : Piece::all($line->family, array_slice($line->words, 1), $this->names);
    }

    /**
     * The whole command with these pieces.
     *
     * @param  list<string>  $raws
     */
    public function whole(array $raws, ?Line $line = null): string
    {
        $line ??= $this->line;

        return Front::text($this->fronts).$line->with([$line->words[0], ...$raws]);
    }

    /** The egg's command for this server: what other extensions put in front stays there. */
    public function origin(): string
    {
        return Front::keep($this->command, $this->original);
    }

    /**
     * As it goes into the panel: the values of the person's own variables instead of their names. So the command is right also when this extension is
     * switched off or gone.
     */
    public function written(string $command): string
    {
        return (string) preg_replace_callback('/\{\{(\w+)\}\}/', function (array $one): string {
            $is = $this->names->all[$one[1]] ?? null;

            return $is !== null && $is['kind'] === 'own' ? (string) $is['value'] : $one[0];
        }, $command);
    }

    /** The Java of the image, from its name. As Versions reads it. */
    public static function java(string $image, string $label = ''): ?int
    {
        foreach ([$image, $label] as $text) {
            if (preg_match('/(?:java|jdk|jre)[_\-: ]?(\d{1,2})(?!\d)/i', $text, $found) || preg_match('/(?:temurin|openjdk|corretto|zulu|liberica[\w-]*|graalvm[\w-]*):(\d{1,2})(?!\d)/i', $text, $found)) {
                return (int) $found[1];
            }
        }

        return null;
    }

    public function label(string $image): string
    {
        return (string) (array_search($image, (array) $this->server->egg?->docker_images, true) ?: $image);
    }

    /** What the container may really use, in MiB: Wings adds a little to the limit so that a program can reach it. 0: no limit. */
    public static function room(int $limit): int
    {
        return $limit <= 0 ? 0 : (int) round($limit * match (true) {
            $limit <= 2048 => 1.15, $limit <= 4096 => 1.10, default => 1.05,
        });
    }

    /** How a text with spaces is written here: as the egg does it, \"…\" or "…". Null: there is no such place in this command. */
    public function quote(): ?string
    {
        foreach ([$this->first, $this->line] as $line) {
            foreach ($line->words as $word) {
                if (preg_match('/^(\\\\"|")\{\{\w+\}\}\1$/', $word, $sign) === 1) {
                    return $sign[1];
                }
            }
        }

        return null;
    }
}
