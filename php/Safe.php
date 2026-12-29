<?php

declare(strict_types=1);

namespace Startup;

/**
 * What a person may write into a command. A command goes through a shell once, in some images twice. So no sign is let in that means anything to a
 * shell: no quotes, no $, no `, no ; & | < > ( ), no \, no { }, no * ? [ ], no ~, no #, no !, no line break. Letters are plain ones: others can look like
 * a space or turn a line round.
 */
final class Safe
{
    /** One word. */
    public static function value(string $text): bool
    {
        return strlen($text) <= 500 && preg_match('/^[A-Za-z0-9_.,:=+@%\/-]+$/D', $text) === 1;
    }

    /** A few words, for a place that has quotes. None begins like an argument: should an image lose the quotes, it would become one. */
    public static function text(string $text): bool
    {
        return strlen($text) <= 500 && preg_match('/^[A-Za-z0-9_.,:=+@%\/-]+(?: [A-Za-z0-9_.,:=+@%\/-]+)*$/D', $text) === 1 && preg_match('/(?:^| )[-+@]/', $text) === 0;
    }

    /** What a program gets as a variable of its own. No shell reads it, so only line breaks and signs nobody sees are kept out. */
    public static function variable(string $text): bool
    {
        return strlen($text) <= 2000 && mb_check_encoding($text, 'UTF-8') && preg_match('/[\p{Cc}\p{Zl}\p{Zp}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]/u', $text) === 0;
    }

    /**
     * A name for a variable. Not one that changes how a shell, Java, Node or Python itself works: that would be a way round what is not allowed in the
     * command.
     */
    public static function name(string $name): bool
    {
        if (in_array($name, ['NODE_ENV', 'PYTHONUNBUFFERED', 'PYTHONDONTWRITEBYTECODE'], true)) {
            return true;
        }

        return preg_match('/^[A-Z][A-Z0-9_]{1,59}$/D', $name) === 1
            && preg_match('/^(?:LD_|DYLD_|BASH|SH(?:ELL|LVL)|PS\d$|PROMPT_|JAVA|JDK_|_?JAVA_|JVM_|MAVEN_|GRADLE_|CLASSPATH|NODE_|NPM_|BUN_|DENO_|PYTHON|PIP_|VIRTUAL_ENV|PERL|RUBY|GEM_|BUNDLE_|PHP|LUA_|GIT_|SSH_|DOTNET_|CORECLR_|COMPLUS_|MONO_|WINE|PROTON_|STEAM_COMPAT|BOX(?:64|86)_|QEMU_|GCONV_|GLIBC_|MALLOC_|NLSPATH|LOCPATH|LC_|LANG|HOSTALIASES|RES_OPTIONS|RESOLV_|OPENSSL_|SSL_|CURL_|P_SERVER_|SERVER_(?:MEMORY|IP|PORT)$|YOLK_|INTERNAL_IP$|STARTUP|MODIFIED_STARTUP$|PARSED$)/', $name) === 0
            && ! in_array($name, ['PATH', 'HOME', 'USER', 'PWD', 'OLDPWD', 'IFS', 'ENV', 'TZ', 'TERM', 'EDITOR', 'PAGER', 'CDPATH', 'GLOBIGNORE', 'HOSTNAME', 'LOGNAME', 'MAIL', 'OPTIND', 'POSIXLY_CORRECT', 'FUNCNEST', 'TMPDIR', 'EULA'], true);
    }
}
