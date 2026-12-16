---
trigger: model_decision
description: "HEDEFLER projesinde form veri girişi, dinamik şablon alanları (year, select, master_data, user_list, number, date, pasif alanlar), Excel içe/dışa aktarma, panodan yapıştırma, taslak kayıt, onaya gönderme validasyonu veya create/edit/show ekran performansı üzerinde çalışılırken bu teknik kuralları yükle."
---

# HEDEFLER VERİ GİRİŞİ, DOĞRULAMA VE EXCEL TEKNİK KURALLARI

Bu kural dosyası `app/Services/FormEntryS.php`, `app/Services/FormExportS.php`, `app/Http/Controllers/FormEntryC.php`, `resources/views/form_entries/*.blade.php` ve `resources/views/form_entries/partials/*.blade.php` üzerinde yapılan her geliştirmede uygulanır.

---

## 1. TÜM 10 SÜTUN TİPİ DOĞRULAMA MATRİSİ

| Alan Tipi | Zorunluysa Boş Kontrolü | Doluysa Geçerlilik Kuralı | Excel / Yapıştırma | Kayıt & Düzenleme Notu |
|---|---|---|---|---|
| `year` | Boş olamaz | `year_mode` / `year_custom_list` / `year_past` / `year_future` ile çözülen izinli yıl listesinde olmalıdır. | `.0` ve ` (Hedef Yılı)` eki temizlenir; listede yoksa boş bırakılıp `unmatchedDropdowns`'a eklenir. | Geçersiz kayıtlı yıl `/edit`'te `<option value="">` üzerinde açıkça `Geçersiz - Değiştirin` uyarısı ve kırmızı çerçeve alır. |
| `select` | Boş olamaz | Şablon `options` dizisi/haritası içinde olmalıdır (sayısal/Türkçe normalizasyon dahil). | Eşleşmeyeni boş bırakır ve uyarır. | Eski taslakta şablondan kaldırılmış seçenek kaldıysa onaya gönderilmez. |
| `master_data` (Bağımsız) | Boş olamaz | Tipin (`master_data_type_id`) DB'deki öğeleri içinde olmalıdır (öğe tanımı varsa). | `TÜRKİYE -> Türkiye`, `levha -> LEVHA`, `11,60 -> 11,6` gibi kanonik DB adına dönüştürülür; yoksa boş bırakılır. | Sadece bağlı alanlar değil bağımsız `master_data` alanları da `validateRowsForSubmission()` içinde denetlenir. |
| `master_data` (Bağlı/Cascading) | Üstte alt seçenek varsa boş olamaz | Önce üst alan (`parent_id`) dolu ve geçerli olmalı, ardından alt değer o üst öğeye (`parent_id`) bağlı olmalıdır. | Üst seçilmemiş veya üstle uyuşmayan alt değer boş bırakılır (`_clearedMismatches` + modal). | Bağlı tip için seçili üst öğenin hiç alt öğesi yoksa alan pasiftir ve zorunluluk aranmaz. |
| `user_list` | Boş olamaz | `users.is_active = 1` olan ve alanın `options.excluded_user_ids` listesinde **olmayan** geçerli kullanıcı olmalıdır (`getUserScope` dahil). | Excel/yapıştırmada yalnızca alanın kendi `excluded_user_ids` + yetki listesi kullanılır; gevşek `includes`/`str_contains` alt-metin araması **YASAKTIR**. | Tek izinli kullanıcı (`filter_by_user_group` normal kullanıcı) varsa satır değeri otomatik kullanıcıya kilitlenir. |
| `number` | Boş veya `'-'` olamaz | Geçerli sayı formatında olmalıdır (`3.125,47`, `3.125`, `12,5`, `622641.51`, `1250`). Tek `'-'` boş sayılır. | `ABC`/`YOK` gibi sayı dışı metinler boş bırakılıp uyarılır; `is_int/is_float` kontrolü string'den önce gelir. | `saveEntry()` içinde `'-'` boş olarak temizlenir. |
| `date` | Boş olamaz | Gerçek takvim tarihi olmalıdır (`checkdate`). | Import/yapıştırmada Excel seri tarihi (`46372`) ve `GG.AA.YYYY` → `YYYY-MM-DD`'ye çevrilir; geçersizse boş bırakılıp uyarılır. | Doğrudan gönderimde (`validateRowsForSubmission` ve live `getFieldValidationIssue`) ham Excel seri numarası (`46372`) geçersiz sayılır (`allowExcelSerial=false`). |
| Pasif / Koşullu Pasif | Atlanır | Değer saklamaz (`''`). | Sütun sırasından bağımsız olarak satırdaki tüm hücreler ve bağımsız alanlar okunduktan sonra temizlenir. | Koşul alanı değişince `clearNewlyDisabledFields()` ve `saveEntry()` eski ("hayalet") veriyi sıfırlar. |
| `text` / `textarea` | Boş olamaz | Serbest metin (özel liste kısıtı yok). | Görünmez Unicode boşluk temizliği uygulanır. | Pasifse `'-'` gösterilir, DB'ye `''` kaydedilir. |
| `auto_user` | Sistem doldurur | Oturumdaki kullanıcı adı. | Değiştirilmez / oturum kullanıcısına tamamlanır. | Kullanıcının girdiği gerçek veri kontrolünde (`hasRealUserData` / boş satır tespiti) hariç tutulur. |

---

## 2. BACKEND MİMARİ SÖZLEŞMESİ (`FormEntryS` & `FormEntryC`)
1. **Tek Doğruluk Kaynağı (`FormEntryS`):**
   - `normalizeCompareValue()`, `foldTurkishValue()`, `resolveAllowedYears()`, `resolveAllowedSelectOptions()`, `resolveExcludedUserIds()`, `normalizeDateValue()`, `normalizeNumericString()` metotları ortak yardımcıdır; aynı mantık controller/blade içinde farklı kurallarla yeniden yazılmaz.
2. **O(1) Performans Zorunluluğu (N+1 Yasağı):**
   - `validateRowsForSubmission()` içinde veritabanı sorguları (`master_data_items`, `users`) ve şablon haritaları (`allowedYearsByField`, `allowedSelectByField`, `disabledConditionMap`, `requiredConditionMap`, `calcConditionMap`) **satır döngüsünden önce tek seferde** hazırlanır.
   - 775+ satır doğrulaması `< 1 sn` seviyesinde kalmalıdır.
3. **Excel Import 3 Aşamalı Sıra (`FormEntryC::importExcel`):**
   - **Aşama 1:** Yalnızca `is_disabled` statik pasif alanları atla; birleştirilmiş hücre (`$mergedTopLeftMap`), `is_int/is_float` ve tarih/sayı ham verisini oku.
   - **Aşama 2:** Bağımsız `master_data` alanlarını (`İŞYERİ`, `ÜLKE` vb.) kanonik DB adına normalize et, ardından `conditionalDisabledFields` için pasiflik temizliğini çalıştır (böylece `#17` sütunu `#20` sütunundan önce gelse dahi doğru çalışır).
   - **Aşama 3:** Satır boş değilse `year`, `date`, `number` ve bağlı `master_data` (`$cascadingChildSpecs`) doğrulamalarını çalıştır; geçersizleri `''` yapıp `cascading_mismatches` dizisine ekle.

---

## 3. FRONTEND VE VIRTUAL POOL MÜHENDİSLİK KURALLARI (`create.blade.php`, `_entry_row.blade.php`, `show.blade.php`)
1. **Sabit 34 Satırlık Slot-Recycled Virtual Pool:**
   - `:key="slotIdx"` sabit slot döngüsü ve dış `<div>` `padding-top`/`padding-bottom` sarmalayıcısı korunur (Chromium'un `~32,767px` `<td>` spacer yüksekliği kırpmasını tetikleyecek `<tr><td style="height:...">` desenine geri dönülmez).
   - Yatay scroll erken çıkış (`_lastScrollTop` değişmediyse işlem yapma) korunur.
2. **Katı Yasaklar (Geri Dönüşümsüz Render/Syntax Koruması):**
   - `.fast-row` üzerinde `contain: style layout` **KULLANILMAZ** (Chromium paint culling / boş satır bug'ına yol açar).
   - `<select>` içine `<template x-if>` **KONULMAZ** (virtual pool DOM geri dönüşümünü bozar; geçersiz yıl metni `<option value="">` içindeki `x-text` ile gösterilir).
   - Blade Alpine ifadelerinde ham Türkçe kesme işareti (`'A'dan Z'ye'`, `'Geçersiz'`) **YAZILMAZ**; her zaman `i18n` `@json(...)` objesi üzerinden okunur.
   - `@else null` / `@if(...)` gibi inline PHP-JS karışımlarında virgül hatası üretmemek için `@json(...)` kullanılır.
   - `show.blade.php` içinde `<x-app-layout>`'tan önce `<style>` etiketi **KONULMAZ** (Quirks Mode'u tetikler).
   - Hücre içi ağır SVG, `shadow-*`, `transition-*` ve `backdrop-blur-*` eklenmez.
3. **Ortak Client Validasyon & Temizlik:**
   - Tüm tipler için görsel hata vurgusu (`getSelectCellClass`, `getMasterDataCellClass`, `getNumberCellClass`, `date` `:class`) ve `submitForm('submit')` engeli **`getFieldValidationIssue(row, field)`** üzerinden çalışır.
   - Koşul sütunu değiştiğinde (`handleMasterDataChange`, `clearSelect`, `selectDropdownOption`, `year`/`date` `@change`) `clearNewlyDisabledFields(row)` çağrılır.

---

## 4. TESLİM ÖNCESİ ZORUNLU DOĞRULAMA PROTOKOLÜ
Bu dosyalarda yapılan her değişiklikten sonra kullanıcıya teslim etmeden önce:
1. `php -l` (ve projede kuruluysa `vendor/bin/phpstan`) çalıştırılır.
2. `/form-entries/<id>/edit` Blade çıktısı render edilip çıkarılan `<script>` bloğunda `node --check` (`EXIT=0`) doğrulanır.
3. `Notification::fake(); Mail::fake(); Queue::fake(); DB::beginTransaction(); ... DB::rollBack();` içinde:
   - Tüm kısıtlı tipler (`year`, `select`, bağımsız/bağlı `master_data`, `user_list`, `number`, `date`),
   - `saveEntry()` koşullu pasif temizliği (`İŞYERİ=LEVHA` iken `#17`),
   - `importExcel()` sütun sırası + geçersiz veri reddi testi,
   - Mevcut çok satırlı form (`#239` / `#254`) regresyon ve hız testi (`< 1.5 sn`) çalıştırılıp doğrulanır.
