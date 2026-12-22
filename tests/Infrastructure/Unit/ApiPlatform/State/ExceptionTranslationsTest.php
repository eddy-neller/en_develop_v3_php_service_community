<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Unit\ApiPlatform\State;

use App\Domain\SharedKernel\Exception\DomainException;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Yaml\Yaml;

/**
 * Garde-fou : chaque message d'exception métier a sa traduction française, et chaque traduction
 * sert encore. Sans elle, le détail de l'erreur resterait en anglais pour un client en français,
 * sans qu'aucun test ne le voie.
 *
 * Un message est un littéral passé à `new X('…')` (`new self('…')` dans une factory) quand X hérite
 * de `DomainException`, ou le message par défaut d'un constructeur redéfini. Un message composé
 * ailleurs (concaténation, variable) échappe à ce relevé : il passe ses valeurs en `parameters`.
 */
final class ExceptionTranslationsTest extends TestCase
{
    private const string SOURCES = __DIR__ . '/../../../../../src';

    private const string TRANSLATIONS = __DIR__ . '/../../../../../translations/exceptions.fr.yaml';

    private const string LITERAL = "'((?:[^'\\\\]|\\\\.)*)'";

    public function testEveryDomainMessageHasAFrenchTranslation(): void
    {
        $missing = array_diff(array_keys($this->messages()), array_keys($this->translations()));

        self::assertSame([], array_values($missing), "Missing in translations/exceptions.fr.yaml:\n  - " . implode("\n  - ", $missing));
    }

    public function testEveryTranslationIsStillUsed(): void
    {
        $stale = array_diff(array_keys($this->translations()), array_keys($this->messages()));

        self::assertSame([], array_values($stale), "Unused in translations/exceptions.fr.yaml:\n  - " . implode("\n  - ", $stale));
    }

    public function testATranslationKeepsTheValuesOfItsMessage(): void
    {
        $mismatches = [];

        foreach ($this->translations() as $message => $translation) {
            if ($this->placeholders($message) !== $this->placeholders($translation)) {
                $mismatches[] = $message;
            }
        }

        self::assertSame([], $mismatches);
    }

    /**
     * @return array<string, list<string>> message => fichiers qui le lèvent
     */
    private function messages(): array
    {
        $messages = [];

        foreach ($this->sourceFiles() as $path) {
            $code = (string) file_get_contents($path);
            $class = $this->declaredClass($code);

            if (null === $class) {
                continue;
            }

            preg_match_all('#new (\\\\?[\\w\\\\]+)\\(' . self::LITERAL . '#', $code, $instantiations, PREG_SET_ORDER);

            foreach ($instantiations as [, $name, $literal]) {
                $instantiated = in_array($name, ['self', 'static'], true) ? $class : $this->resolve($name, $code);

                if ($this->isDomainException($instantiated)) {
                    $messages[$this->unescape($literal)][] = $path;
                }
            }

            if ($this->isDomainException($class)) {
                preg_match_all('#string \\$message = ' . self::LITERAL . '#', $code, $defaults);

                foreach ($defaults[1] as $literal) {
                    $messages[$this->unescape($literal)][] = $path;
                }
            }
        }

        unset($messages['']);

        return $messages;
    }

    /**
     * @return array<string, string>
     */
    private function translations(): array
    {
        /** @var array<string, string> $translations */
        $translations = Yaml::parseFile(self::TRANSLATIONS);

        return $translations;
    }

    /**
     * @return list<string>
     */
    private function sourceFiles(): array
    {
        $files = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::SOURCES)) as $file) {
            if ('php' === $file->getExtension()) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    private function declaredClass(string $code): ?string
    {
        if (
            1 !== preg_match('#^namespace ([^;]+);#m', $code, $namespace)
            || 1 !== preg_match('#^(?:final |abstract )?(?:readonly )?class (\\w+)#m', $code, $class)
        ) {
            return null;
        }

        return $namespace[1] . '\\' . $class[1];
    }

    private function resolve(string $name, string $code): string
    {
        if (str_starts_with($name, '\\')) {
            return substr($name, 1);
        }

        if (1 === preg_match('#^use ([\\w\\\\]+\\\\' . preg_quote($name, '#') . ');#m', $code, $import)) {
            return $import[1];
        }

        preg_match('#^namespace ([^;]+);#m', $code, $namespace);

        return ($namespace[1] ?? '') . '\\' . $name;
    }

    private function isDomainException(string $class): bool
    {
        return class_exists($class) && is_a($class, DomainException::class, true);
    }

    private function unescape(string $literal): string
    {
        return strtr($literal, ["\\'" => "'", '\\\\' => '\\']);
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $text): array
    {
        preg_match_all('#%\\w+%#', $text, $matches);
        $placeholders = $matches[0];
        sort($placeholders);

        return $placeholders;
    }
}
