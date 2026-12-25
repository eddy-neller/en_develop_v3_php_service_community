<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Function;

use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\Node;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

/**
 * `JSON_TEXT(champ, 'fr')` : le texte rangé sous cette clé d'un champ JSONB, `NULL` si elle n'y est
 * pas. Pour un texte traduit (`{"en": "…", "fr": "…"}`), la clé est la langue.
 */
final class JsonTextFunction extends FunctionNode
{
    private Node $field;

    private Node $key;

    public function getSql(SqlWalker $sqlWalker): string
    {
        return sprintf(
            '(%s ->> %s)',
            $sqlWalker->walkStringPrimary($this->field),
            $sqlWalker->walkStringPrimary($this->key),
        );
    }

    public function parse(Parser $parser): void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);

        $this->field = $parser->StringPrimary();

        $parser->match(TokenType::T_COMMA);

        $this->key = $parser->StringPrimary();

        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }
}
