# Unicode conformance

The ordinary Pest suite is offline and includes fixed boundary and regression tests. The additional runner checks the official Unicode normalization and extended grapheme break datasets for the Unicode version supported by the installed ICU. Do not compare test vectors for a newer Unicode version against an older ICU implementation.

```bash
version=$(php -r 'echo implode(".", array_slice(IntlChar::getUnicodeVersion(), 0, 3));')
mkdir -p /tmp/componenta-unicode
curl --fail --location --retry 3 "https://www.unicode.org/Public/$version/ucd/NormalizationTest.txt" -o /tmp/componenta-unicode/NormalizationTest.txt
curl --fail --location --retry 3 "https://www.unicode.org/Public/$version/ucd/auxiliary/GraphemeBreakTest.txt" -o /tmp/componenta-unicode/GraphemeBreakTest.txt
composer conformance -- /tmp/componenta-unicode/NormalizationTest.txt /tmp/componenta-unicode/GraphemeBreakTest.txt
```

The shared fixture reader rejects mismatched headers, empty or truncated datasets, data after the EOF marker, malformed scalar values, missing core normalization sections, non-alternating grapheme boundary tokens and mismatched declared grapheme vector counts. It also checks UAX #15 conformance condition 2 for every Unicode scalar not explicitly listed in Part 1 (all four forms must be identical to the input); it verifies all four normalization forms, grapheme chunking at all chunk sizes, length, all bounded slices and remainders, masking with every relevant prefix/suffix combination, truncation budgets, and exact matching for all contiguous code-point substrings (including partial graphemes, an empty needle and missing matches) from every relevant offset. Expected boundaries come directly from the official test vectors. Word segmentation may have ICU locale tailoring. Full case folding uses mbstring's Unicode data, which may have a different version from ICU; the Pest suite separately checks its default and canonical caseless contracts.

Data: [Unicode Character Database](https://www.unicode.org/ucd/), [Unicode data license](https://www.unicode.org/license.txt). The fixtures are fetched separately, not redistributed in this repository.

## Case folding (PHP 8.5)

PHP 8.5 mbstring uses Unicode 17.0 data regardless of the runtime ICU version (see [PHP mbstring manual](https://www.php.net/mbstring)). The additional runner requires the complete 1,585-entry default full mapping for Unicode 17.0 and checks default full mappings (C/F) from the official CaseFolding.txt, including identity mappings for every Unicode scalar value, as well as equality symmetry and folding idempotence for every listed full mapping.

```bash
curl --fail --location --retry 3 "https://www.unicode.org/Public/17.0.0/ucd/CaseFolding.txt" -o /tmp/componenta-unicode/CaseFolding.txt
composer casefold -- /tmp/componenta-unicode/CaseFolding.txt /tmp/componenta-unicode/NormalizationTest.txt
```

The runner rejects PHP versions outside the 8.5 minor series, rather than silently testing a potentially different mbstring Unicode version. Normalization conformance also checks canonical comparison for every pair in each official normalization vector. When the optional second argument is provided, the case-fold runner independently checks D145 canonical caseless comparison for all 25 ordered pairs in every version-matched normalization vector and both directions of every full case-fold mapping. The expected initial NFD comes from the official normalization fixture; case folding is performed by simultaneous literal substitutions from the official CaseFolding.txt map, followed by native ICU NFD. This deliberately does not call the library's case-fold implementation to construct the expected equality result. The final NFD uses the runtime ICU, whose behavior is checked separately by the normalization conformance runner. CI always supplies both fixtures.

## Unicode transcoding

Run `php tools/check-transcoding.php` to verify every Unicode scalar value, in bounded batches, in both directions between UTF-8 and the explicit UTF-16LE, UTF-16BE, UTF-32LE and UTF-32BE encodings. Expected UTF-16 surrogate pairs and UTF-32 code units are built directly with pack(), independently of iconv and mb_convert_encoding. This includes noncharacters and NUL, but excludes surrogate code points, which are not Unicode scalar values. The runner also verifies generic UTF-16/32 with a big-endian BOM, little-endian BOM and no BOM, and both byte orders plus generic output for all 63,488 BMP scalar values in UCS-2.

Legacy encoding conversion is checked by portable round-trip tests using the platform's native decoding mappings. The library rejects a conversion that changes the decoded Unicode sequence even when the native converter does not report an error.

The portability workflow additionally runs the ordinary suite, static analysis, version-matched official normalization and grapheme tests, Unicode 17.0 default full case folding, and full scalar transcoding checks on macOS and Windows. The normalization and grapheme fixtures are selected separately for each platform's actual ICU Unicode version. Mutation testing and benchmarks run on Linux. Native legacy mapping differences are intentional; the test oracle checks character preservation rather than requiring identical legacy byte spellings on all platforms.

## Search resource regressions

The Pest suite includes adversarial literal-search inputs at 120,000 and 240,000 bytes for byte, code-point and grapheme searches and reverse delimiter extraction, including absent complementary anchors and long matches with both anchors present but no full match. Dedicated memory-regression checks assert that absent complementary anchors avoid allocation of the large KMP table. On Linux it compares process CPU time rather than wall-clock time, with a generous absolute floor and a growth allowance of 3.4 when the input doubles. This is a coarse quadratic-regression detector, not a proof of complexity or a microbenchmark. All platforms check the exact absence result; PHPBench remains the separate measurement tool. These cases are included in mutation testing, so changes that reintroduce unbounded native searches can be detected by behavior rather than internal mocks.

## Malformed Unicode inputs

Run `php tools/check-invalid-unicode.php` to compare UTF-8 validation and identity conversion with an independent, byte-oriented grammar based on [Unicode 17.0, §3.9.3, Table 3-7](https://www.unicode.org/versions/Unicode17.0.0/core-spec/chapter-3/) and [RFC 3629 §4](https://www.rfc-editor.org/rfc/rfc3629#section-4). The generated corpus exhausts one- and two-byte strings, three- and four-byte boundary combinations, three-byte overlong and surrogate encodings, and four-byte overlong and F4 out-of-range encodings. It includes valid inputs and invalid sequences embedded in valid text. The UTF-16/32 checks cover every isolated surrogate, malformed UTF-16 pairs, incomplete code units, out-of-range UTF-32 values, and malformed BOM-prefixed input, in both byte orders. Invalid inputs must throw the documented argument exception even for identity conversions. Counts are generated test cases, not a claim that every possible byte string is exhausted. This runner executes on all three CI platforms separately from mutation testing.

## Legacy single-byte encodings

The ordinary test suite also checks every defined byte in ASCII, ISO-8859-1, Windows-1251, Windows-1252 and KOI8-R against fixed Unicode mappings, cross-checked independently with Python's standard codecs. It covers both conversion directions, complete payloads with NUL, identity conversions, unrepresentable ASCII output and cross-encoding Cyrillic/Latin examples. Undefined Windows code-page positions remain platform-dependent; they are not asserted to have a universal mapping.

The cursor tests also enforce the documented compact prefix-table memory bound on a long adversarial scan and ensure that an impossible remaining range never allocates that table. They measure peak PHP heap use after creating the inputs and warming the class, with allowance for VM and coverage overhead; these are resource-regression tests, not assertions about exact allocator internals.

## Mutation reporting

`composer mutation` retains Pest's normal score and exit behavior, but the mutation-only bootstrap also subscribes to Pest 4's finished-suite event. It reports `Strict mutation score` as tested mutations divided by all generated mutations (timeouts, uncovered, surviving and pending mutations remain in the denominator) and identifies each timed-out mutation by source location, mutator, run-specific ID and duration. A timeout is not automatically credited as an assertion failure in this additional metric: some mutations genuinely prevent progress, whereas others may time out because a test or runner is slow. The standard Pest score and this conservative score are intentionally reported separately. This diagnostic uses the Pest 4 mutation plugin's event API; it is not part of the production package.

## Text properties and binary equality

Run `php tools/check-text-contracts.php` to test the public whitespace and hard-line-ending functions over all Unicode scalar values, with an explicit 25-scalar White_Space table from [Unicode 17.0 PropList.txt](https://www.unicode.org/Public/17.0.0/ucd/PropList.txt) and independently constructed UTF-8 bytes. The runner also tests every ordered pair of whitespace and hard-line-ending characters, including the CRLF exception, and all 65,536 ordered byte pairs for exact and ASCII-caseless comparison, including NUL-containing strings. It runs on each CI platform independently of mutation testing.

Empty and whole-range operations also have resource-regression tests on large non-ASCII strings: public slicing, splitting and truncation must preserve exact results without allocating a large temporary string when byte-length bounds suffice. Invalid UTF-8 arguments remain rejected before these fast paths.

## Dependency audit

The quality workflow runs `composer audit --locked --abandoned=report` against the resolved dependency set. Security findings remain CI failures; abandoned development packages are reported separately. PHPBench currently requires the abandoned `doctrine/annotations` package. Neither PHPBench nor that transitive dependency is required by applications using Componenta String. The workflow pins its checkout and PHP setup actions to reviewed release commits and does not persist checkout credentials.
