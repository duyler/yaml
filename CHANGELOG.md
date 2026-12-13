# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.1.0] - 2026-12-13

### Fixed

- Compact nested block collections are now parsed inside sequence entries:
  `- key: value`, `- - a`, multi-line continuations (`- name: x` + `  in: query`,
  `- key:` + indented block value) and deep chains. Previously rejected with
  `UnsupportedFeatureException` ("Compact nested collections are not supported").
- Indicator characters `& * ! | >` inside plain scalars (keys and values, e.g.
  `contentType: image/*`, `application/*: {}`) no longer terminate the scalar.
  Per YAML 1.2.2 ns-plain only the first character of a node is an indicator.
  Previously rejected with `SyntaxException` ("Alias name is empty" /
  "Unexpected content after document root node").

### Changed

- README Limitations: item 3 (compact nested block collections) removed,
  items 4-17 renumbered to 3-16.
- Behavior change (minor release, owner-approved): inputs previously rejected
  with `UnsupportedFeatureException`/`SyntaxException` by the three fixes above
  are now parsed.

## [1.0.0]

Initial release.
