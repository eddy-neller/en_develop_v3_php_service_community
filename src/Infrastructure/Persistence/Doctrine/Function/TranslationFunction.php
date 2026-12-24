<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Function;

use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\Node;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

/**
 * `TRANSLATION(champ, 'fr')` : la valeur d'un texte traduit dans une langue, `NULL` s'il n'y est pas
 * traduit. Le champ est un JSONB par langue (`{"en": "…", "fr": "…"}`).
 */
final class TranslationFunction extends FunctionNode
{
    private Node $text;

    private Node $locale;

    public function getSql(SqlWalker $sqlWalker): string
    {
        return sprintf(
            '(%s ->> %s)',
            $sqlWalker->walkStringPrimary($this->text),
            $sqlWalker->walkStringPrimary($this->locale),
        );
    }

    public function parse(Parser $parser): void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);

        $this->text = $parser->StringPrimary();

        $parser->match(TokenType::T_COMMA);

        $this->locale = $parser->StringPrimary();

        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }
}
