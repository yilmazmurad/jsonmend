[English](README.md) | Türkçe

# jsonmend

[![CI](https://github.com/yilmazmurad/jsonmend/actions/workflows/ci.yml/badge.svg)](https://github.com/yilmazmurad/jsonmend/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/php-8.3%20%7C%208.4-777bb4)
![Lisans](https://img.shields.io/badge/lisans-MIT-green)

PHP 8.3+ için çalışma zamanı bağımlılığı olmayan küçük bir kütüphane. Şunları uygular:

- **RFC 6901 JSON Pointer**: pointer ayrıştırma, kaçış (`~0` / `~1`), çözümleme ve varlık kontrolü
- **RFC 6902 JSON Patch**: `add`, `remove`, `replace`, `move`, `copy`, `test`. Yamalar **atomik** uygulanır: ya sonucun tamamını alırsınız ya da bir istisna. Yarım uygulanmış belge asla dönmez.
- **JSON Patch diff**: A belgesini B belgesine dönüştüren bir RFC 6902 yaması üretir
- **RFC 7396 JSON Merge Patch**: `apply` ve merge patch üreten bir `diff`

Resmî [json-patch-tests](https://github.com/json-patch/json-patch-tests) test setindeki devre dışı bırakılmamış tüm vakaları geçer.

## Özellikler

- **`{}` ile `[]` birbirine karışmaz.** JSON nesneleri `\stdClass`, JSON dizileri PHP listesidir. Bu, `json_decode($json, false)` çıktısının ta kendisidir. Boş nesne hiçbir zaman boş diziye dönüşmez.
- **Sıkı dizi indeksleri.** `0`, `1`, `10` geçerlidir. `01`, `1e0`, `-1` ve `+1` reddedilir. `-` "son elemandan sonrası" anlamına gelir (yalnızca `add` kabul eder).
- **Sayıya benzeyen nesne anahtarları** (`"0"`, `"01"`, `"-"`, `""`) diğer anahtarlar gibi çalışır.
- **Tipli istisnalar**, hata veren işlemin sıfırdan başlayan indeksini bildirir.
- **Değişmezlik.** Girdi belgeleri ve yamalar asla değiştirilmez; sonuçlar derin kopyadır.
- `test` için JSON eşitliği: `1 == 1.0`, nesnelerde üye sırası önemsizdir, dizilerde sıra önemlidir.
- Kolaylık: ilişkisel PHP dizileri girdi olarak kabul edilir ve nesneye çevrilir.

## Kurulum

PHP **8.3 veya üstü** gerekir. Çalışma zamanı bağımlılığı yoktur (`ext-json` PHP çekirdeğinin parçasıdır).

Paket **henüz Packagist'te yayımlanmadı**. Bu yüzden GitHub deposunu VCS deposu olarak ekleyin:

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/yilmazmurad/jsonmend" }
    ],
    "require": {
        "yilmazmurad/jsonmend": "^1.0"
    }
}
```

```bash
composer update yilmazmurad/jsonmend
```

Paket ileride Packagist'e eklenirse tek başına `composer require yilmazmurad/jsonmend` yeterli olacak.

## Kullanım

### JSON Patch (RFC 6902)

```php
use Yilmazmurad\JsonMend\Json;
use Yilmazmurad\JsonMend\JsonPatch;

$doc = Json::decode('{"name":"jsonmend","tags":["php"],"meta":{}}');

$new = JsonPatch::apply($doc, '[
  {"op":"add",     "path":"/tags/-", "value":"json"},
  {"op":"replace", "path":"/name",   "value":"JsonMend"},
  {"op":"test",    "path":"/meta",   "value":{}}
]');

echo Json::encode($new);
// {"name":"JsonMend","tags":["php","json"],"meta":{}}

// JSON metin girer, JSON metin çıkar:
echo JsonPatch::applyJson('{"a":1}', '[{"op":"move","from":"/a","path":"/b"}]'); // {"b":1}
```

Yama; JSON metni, `\stdClass` / ilişkisel dizilerden oluşan bir liste ya da bir `Patch` nesnesi olabilir.
Yamayı `Patch::from()` ile bir kez ayrıştırırsanız istediğiniz kadar uygulayabilirsiniz:

```php
use Yilmazmurad\JsonMend\Operation;
use Yilmazmurad\JsonMend\Patch;

$patch = Patch::fromOperations([
    Operation::test('/version', 1),
    Operation::replace('/version', 2),
    Operation::add('/items/-', ['id' => 3]),   // ilişkisel dizi => JSON nesnesi
    Operation::copy('/items/0', '/first'),
    Operation::move('/old', '/new'),
    Operation::remove('/tmp'),
]);

$patch->apply($docA);
$patch->apply($docB);
echo $patch->toJson();             // RFC 6902 JSON biçimine geri serileştirir
```

### Diff: JSON Patch üretmek

```php
$patch = JsonPatch::diff($doc, $new);
echo $patch->toJson();
// [{"op":"replace","path":"/name","value":"JsonMend"},{"op":"add","path":"/tags/-","value":"json"}]

// Garanti: Json::equals(JsonPatch::apply($doc, $patch), $new) === true
```

### JSON Merge Patch (RFC 7396)

```php
use Yilmazmurad\JsonMend\MergePatch;

echo MergePatch::applyJson(
    '{"title":"Hello","author":{"name":"A","email":"a@x"}}',
    '{"title":"Hi","author":{"email":null}}',
);
// {"title":"Hi","author":{"name":"A"}}

$mp = MergePatch::diff(Json::decode('{"a":1,"b":{"c":2}}'), Json::decode('{"b":{"c":3},"d":[]}'));
echo Json::encode($mp); // {"a":null,"b":{"c":3},"d":[]}
```

### JSON Pointer (RFC 6901)

```php
use Yilmazmurad\JsonMend\Pointer;

$p = Pointer::parse('/a~1b/0');            // token'lar: ["a/b", "0"]
$p->get(Json::decode('{"a/b":["x"]}'));    // "x"
$p->has($doc);                              // bool; null değerler de "var" sayılır
(string) Pointer::fromTokens(['m~n', '']);  // "/m~0n/"
Pointer::escape('a/b');                     // "a~1b"
```

## API özeti

| Sınıf | Başlıca metotlar |
|---|---|
| `JsonPatch` | `apply(mixed $doc, Patch\|string\|iterable $patch): mixed`, `applyJson(string, string, bool $pretty = false): string`, `diff(mixed $a, mixed $b): Patch` |
| `Patch` | `from(mixed)`, `fromOperations(iterable)`, `apply(mixed)`, `operations()`, `toArray()`, `toJson()`, `concat()`, `count()`, iterable, `JsonSerializable` |
| `Operation` | `add()`, `remove()`, `replace()`, `move()`, `copy()`, `test()`, `fromJson()`, `toObject()`, public `type`, `path`, `from`, `value()` |
| `MergePatch` | `apply(mixed $target, mixed $patch): mixed`, `applyJson()`, `diff(mixed $source, mixed $target): mixed` |
| `Pointer` | `parse()`, `fromTokens()`, `root()`, `get()`, `has()`, `tokens()`, `append()`, `parent()`, `last()`, `isProperPrefixOf()`, `escape()`, `unescape()`, `parseIndex()` |
| `Json` | `decode()`, `encode()`, `equals()`, `import()` (derin kopya + normalize), `toArray()` (kayıplı), `isObject()`, `isArray()` |

### Değer modeli

| JSON | PHP |
|---|---|
| nesne | `\stdClass` |
| dizi | `list<mixed>` |
| string / sayı / bool / null | `string` / `int\|float` / `bool` / `null` |

Düz PHP dizileri verdiğinizde, liste olmayan her dizi nesneye çevrilir. **Boş PHP dizisi her zaman JSON
dizisi kabul edilir.** `{}` gerekiyorsa `new \stdClass()` kullanın ya da JSON'u `Json::decode()` ile çözün.

## Hata yönetimi

Tüm istisnalar `Yilmazmurad\JsonMend\Exception\JsonMendException` sınıfından türer (bir `RuntimeException`).
Hata belirli bir işleme bağlıysa `getOperationIndex()` o işlemin sıfırdan başlayan indeksini döndürür ve
mesaj `Operation #N:` ile başlar.

| İstisna | Ne zaman |
|---|---|
| `InvalidPatchException` | Yama bir liste değilse, işlem bir nesne değilse, `op` bilinmiyorsa, `path`/`from`/`value` eksik ya da yanlış tipteyse, pointer hatalıysa ya da bir `move` işlemi kendi `from` konumunun altına taşımaya çalışıyorsa |
| `PointerException` | Bir konum yoksa, indeks aralık dışında ya da geçersizse (`01`, `1e0`, izin verilmeyen yerde `-`) veya pointer bir skaler değerin içine girmeye çalışıyorsa. `getPointer()` pointer'ı döndürür |
| `PatchTestFailedException` | Bir `test` işlemi eşleşmediyse. `getPath()`, `getExpected()`, `getActual()` |
| `InvalidDocumentException` | Girdi JSON ile ifade edilemiyorsa (resource, `stdClass` dışı nesne, NAN/INF, geçersiz JSON metni) ya da `MergePatch::diff()` bir üyeyi `null` yapmak zorunda kalıyorsa (RFC 7396 bunu ifade edemez) |

```php
use Yilmazmurad\JsonMend\Exception\JsonMendException;
use Yilmazmurad\JsonMend\Exception\PatchTestFailedException;

try {
    $result = JsonPatch::apply($doc, $patch);
} catch (PatchTestFailedException $e) {
    // ön koşul sağlanmadı (ör. iyimser eşzamanlılık kontrolü)
} catch (JsonMendException $e) {
    error_log($e->getMessage()); // "Operation #0: array index 5 is out of bounds (size 1) at "/tags/5""
}
```

## Diff hakkında notlar

- `JsonPatch::diff()` nesneleri üye üye karşılaştırır. Dizilerde ortak baş ve son kısmı atlar, kalan
  elemanları konum konum karşılaştırır ve uzunluk farkı için `add`/`remove` işlemleri ekler. Sonuç her
  zaman geri dönüşümlüdür (`apply(diff(a, b), a) == b`). Ancak her zaman mümkün olan en küçük yama
  değildir: `move`/`copy` üretmez ve tam LCS çalıştırmaz.
- Hedef belge bir nesne üyesini `null` yapıyorsa `MergePatch::diff()` `InvalidDocumentException`
  fırlatır, çünkü RFC 7396'da `null` "sil" anlamına gelir.
- Belge kökünü silmek (`{"op":"remove","path":""}`) reddedilir.

## Testler

```bash
composer install
composer test        # PHPUnit: birim testleri + resmî json-patch-tests seti
composer analyse     # PHPStan, level max
composer check       # ikisi birden
```

Test seti şunları içerir:

- pointer, patch, merge patch, diff ve değer modeli için birim testleri
- resmî [json-patch-tests](https://github.com/json-patch/json-patch-tests) (`tests.json` + `spec_tests.json`); `tests/fixtures/json-patch-tests` klasörüne değiştirilmeden kopyalanmıştır (Apache-2.0, ayrıntılar o klasördeki README'de). Devre dışı vakalar atlanır
- RFC 7396 Ek A'daki tüm örnekler
- `diff()` için sabit ve rastgele üretilmiş belgelerle geri dönüşüm (property) testleri

CI, PHP 8.3 ve 8.4 üzerinde çalışır.

## Lisans

[MIT](LICENSE) © 2026 Murat Yılmaz. Projeye eklenen test dosyaları © json-patch-tests yazarları, Apache-2.0.
