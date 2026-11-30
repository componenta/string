# Unicode conformance

The ordinary Pest suite is offline and includes fixed boundary and regression tests. The additional runner checks the official Unicode normalization and extended grapheme break datasets for the Unicode version supported by the installed ICU. Do not compare test vectors for a newer Unicode version against an older ICU implementation.

```bash
version=$(php -r 'echo implode(".", array_slice(IntlChar::getUnicodeVersion(), 0, 3));')
mkdir -p /tmp/componenta-unicode
curl --fail --location --retry 3 "https://www.unicode.org/Public/$version/ucd/NormalizationTest.txt" -o /tmp/componenta-unicode/NormalizationTest.txt
curl --fail --location --retry 3 "https://www.unicode.org/Public/$version/ucd/auxiliary/GraphemeBreakTest.txt" -o /tmp/componenta-unicode/GraphemeBreakTest.txt
composer conformance -- /tmp/componenta-unicode/NormalizationTest.txt /tmp/componenta-unicode/GraphemeBreakTest.txt
```

The runner rejects mismatched fixture versions and empty datasets; it verifies all four normalization forms, grapheme chunking, length, slicing and exact matching of each cluster from its boundary. Word segmentation may have ICU locale tailoring. Full case folding uses mbstring's Unicode data, which may have a different version from ICU; the Pest suite separately checks its default and canonical caseless contracts.

Data: [Unicode Character Database](https://www.unicode.org/ucd/), [Unicode data license](https://www.unicode.org/license.txt). The fixtures are fetched separately, not redistributed in this repository.
