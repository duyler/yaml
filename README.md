# Yaml

YAML 1.2.2 parser for PHP with strict typing. Independent implementation of the YAML 1.2.2 specification: block and flow collections, multi-document files, anchors, aliases, merge keys, and tags. Errors are reported as typed exceptions carrying the file, line, and column of the failure; silent null results are never returned for invalid input.

## Requirements

- PHP 8.4 or 8.5

## Installation

```bash
composer require duyler/yaml
```

## Usage

Parse a single document:

```php
use Duyler\Yaml\Yaml;

$value = Yaml::parse($input);
```

Parse every document of a multi-document stream:

```php
$values = Yaml::parseAll($input);
```

Parse from a file:

```php
$value = Yaml::parseFile('/path/to/config.yaml');
$values = Yaml::parseAllFile('/path/to/config.yaml');
```

Tune the parser with a typed configuration object:

```php
use Duyler\Yaml\ParseConfig;

$value = Yaml::parse($input, new ParseConfig(maxDepth: 64, maxAliases: 128));
```

Multi-document streams and `%YAML`/`%TAG` directives are supported. `%YAML` accepts version 1.2 only; directives are validated per document.

Built-in tags `!!null`, `!!bool`, `!!int`, `!!float`, `!!str`, `!!binary`, `!!seq`, `!!map`, and `!!merge` are resolved out of the box. A local tag resolves to a `TaggedValue` object holding the tag name and the parsed value:

```php
use Duyler\Yaml\TaggedValue;

$value = Yaml::parse('!custom 42');
// TaggedValue { tag: '!custom', value: 42 }
```

To turn local tags into anything you need, register a handler per tag:

```php
use Duyler\Yaml\Contract\TagHandlerInterface;
use Duyler\Yaml\ParseConfig;
use Duyler\Yaml\TaggedValue;

$handler = new class() implements TagHandlerInterface {
    public function resolve(TaggedValue $value): mixed
    {
        return $value->value * 2;
    }
};

$value = Yaml::parse('!double 21', new ParseConfig(tagHandlers: ['!double' => $handler]));
// 42
```

## Limits

Protection against billion-laughs style attacks and unbounded recursion is built in.

| Option | Default | Description |
| --- | --- | --- |
| maxDepth | 256 | Maximum nesting depth of collections |
| maxAliases | 512 | Maximum number of resolved aliases per document |

## Differences from Symfony Yaml

This package follows the YAML 1.2.2 core schema, where Symfony Yaml keeps YAML 1.1 compatibility in scalar resolution:

| Input | This package | Symfony Yaml |
| --- | --- | --- |
| `yes` | `'yes'` (string) | `true` (boolean) |
| `010` | `'010'` (string) | `8` (octal integer) |
| `1_000` | `'1_000'` (string) | `1000` (integer) |

In the YAML 1.2.2 core schema booleans are only `true` and `false`, octal integers require the `0o` prefix, and underscores are not allowed inside numeric literals, so all three inputs above are plain scalars and resolve to strings.

Unlike Symfony Yaml this package is parse-only: version 1.0 parses YAML and does not dump it; an emitter is a goal for version 2.0. There are no document-type flags: input is always untrusted data, `parse` expects exactly one document and throws on multi-document streams (use `parseAll`), and `parseFile` expects a local filesystem path: wrappers without `stat()` support are rejected up front, stat-capable wrappers are outside that check (see Limitations).

## Limitations

The following deviations from YAML 1.2.2 and package-specific behaviours are
intentional and covered by the test suite. Each example shows the exact input
and the exception or result produced by the current release.

### Behaviour deviations from YAML 1.2.2

1. **Explicit complex keys (`? ...`) are not supported.**

   ```yaml
   ? a
   : 1
   ```

   ```text
   Duyler\Yaml\Exception\SyntaxException: 1:1: Explicit complex keys are not supported
   ```

2. **Multi-line quoted scalars: the closing quote must be on the same line as
   the opening one.** A raw CR inside a quoted scalar acts as a line break and
   produces the same error pointing at the opening quote.

   ```yaml
   a: "x
   y"
   ```

   ```text
   Duyler\Yaml\Exception\UnsupportedFeatureException: 1:4: Multi-line quoted scalars are not supported
   ```

3. **Compact nested block collections are not supported.**

   ```yaml
   - - a
   ```

   ```text
   Duyler\Yaml\Exception\UnsupportedFeatureException: 1:1: Compact nested collections are not supported
   ```

4. **Tags expanded by a `%TAG` directive are not dispatched to tag handlers.**
   Handler dispatch works by the raw `!` prefix only:

   ```yaml
   %TAG !e! tag:example.com,2000:app/
   --- !e!thing 42
   ```

   ```text
   Duyler\Yaml\Exception\UnsupportedTagException: 2:14: Unsupported tag "tag:example.com,2000:app/thing"
   ```

   Workaround: use the raw `!` form and register the handler under that name
   (`!thing 42` with `tagHandlers: ['!thing' => $handler]` resolves normally).

5. **A single trailing comma in flow collections is accepted** — a deliberate
   extension with parity with Symfony Yaml. `{a: 1,}` parses to
   `['a' => 1]` and `[1, 2,]` to `[1, 2]`; empty slots remain errors:

   ```text
   Yaml::parse('[,]')    → SyntaxException: 1:2: Trailing comma in flow collection
   Yaml::parse('[1,,]')  → SyntaxException: 1:3: Trailing comma in flow collection
   ```

6. **The c-printable check is partial** (parity with Symfony Yaml): DEL (U+007F),
   C1 controls (U+0080–U+009F) and non-characters U+FFFE/U+FFFF are accepted
   silently.

   ```php
   Yaml::parse("a: \"\x7F\xC2\x80\xEF\xBF\xBE\xEF\xBF\xBF\"");
   // parsed silently; value bytes: 7f c2 80 ef bf be ef bf bf
   ```

### By design

7. **`!!binary` returns raw bytes**, including invalid UTF-8:
   `Yaml::parse('!!binary gA==')` returns the one-byte string `"\x80"`.

8. **`parseFile` is built for local filesystem paths.** Stream wrappers
   without `stat()` support (`http://…`, `php://filter/…`, `data://…`) are
   rejected up front with `FileNotFoundException`; the check is `is_file()`,
   so stat-capable wrappers registered by the host application — and `ftp://`
   when `allow_url_fopen` is enabled — are outside this guarantee: pass local
   filesystem paths only. Symlinks are dereferenced (a TOCTOU window between
   the `is_file` check and the read is inherent to the API); the file size is
   not limited.

9. **On CR-only input (no LF bytes) error coordinates are reported for line 1
   with a byte column counted from the start of the file.** The input is still
   guaranteed to be rejected — only the diagnostic location is imprecise; a
   fix is planned for 1.x:

   ```php
   Yaml::parse("a: 1\rb: \xFF");
   // InvalidEncodingException: 1:9: Invalid UTF-8 input  (same input with LF: 2:4)
   ```

## Backward compatibility

From 1.0.0 the package follows semantic versioning for the root namespace
`Duyler\Yaml` only: the `Yaml` facade, `ParseConfig`, `TaggedValue`,
`Contract\TagHandlerInterface`, and the `Exception\*` classes. Everything under
`Duyler\Yaml\Internal` is outside the compatibility contract and may change in
any minor or patch release.

`Duyler\Yaml\Exception\YamlException` is the root of every exception the
package throws today and of every exception it will throw in the future,
including the dump exceptions planned for 2.0 — catching it is a future-proof
error-handling strategy.

Contract invariants:

- Subclasses of `ParseException` must keep the four-argument constructor
  `(string $message, int $lineNumber, int $column, ?string $fileName = null)`:
  `Yaml::parseFile()` recreates exceptions with `new $class(...)` to attach the
  file name, so an incompatible subclass leads to an `ArgumentCountError`.
- `ParseConfig` configuration errors are thrown as SPL
  `InvalidArgumentException`, deliberately outside `YamlException` — the split
  between a programmer error and a data error.

## Testing

The test suite combines unit and functional tests with a vendored snapshot of
the official YAML test suite (upstream commit da267a5c) selected by an explicit
whitelist. The suite oracle is self-consistent: both the emitted and the
original document are parsed by this package itself and compared, and error
cases are asserted by exception class.

## Notes for local debugging

Functional tests build nesting depth of 257 levels and alias cascades. With xdebug enabled locally set `xdebug.max_nesting_level` to at least 2048; CI images without xdebug are not affected.
