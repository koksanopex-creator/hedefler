# HEDEFLER PROJESİ ANA KURALLARI VE MİMARİ STANDARTLARI

Bu doküman, **Köksan Hedefler & Dinamik Veri Giriş Sistemi** (`c:\Users\celal.karaman\Desktop\HEDEFLER`) üzerinde çalışan **tüm ajanlar için proje bazlı bağlayıcı anayasadır**.

---

## 1. PROJE KİMLİĞİ VE ORTAM GÜVENLİĞİ
- **Teknoloji Yığını:** Laravel + Blade + Alpine.js + Tailwind CSS + PhpSpreadsheet + MySQL.
- **Lokal Ortam:** `c:\Users\celal.karaman\Desktop\HEDEFLER`, URL `http://localhost:9002`, Veritabanı `hedefler_db`.
  - Lokal `.env` içinde `MAIL_MAILER=log` zorunludur ve `MICROSOFT_*` anahtarları kapalıdır (`#`). Test/simülasyon sırasında gerçek mail ve zil bildirimi atılması **KESİNLİKLE YASAKTIR** (daima `Notification::fake(); Mail::fake(); Queue::fake(); DB::beginTransaction(); ... DB::rollBack();` kullanılır).
- **Canlı Ortam:** Sunucu `172.20.5.10` (`/var/www/hedefler`, `https://kys.koksan.com/hedefler`, Supervisor `hedefler-worker`, `MAIL_MAILER=microsoft-graph`).
  - Kullanıcıdan açık onay gelmeden **ASLA** `git commit`, `git push` veya canlı sunucuya deployment yapılmaz.

---

## 2. ÇEKİRDEK İŞ VE VERİ DOĞRULAMA KURALLARI (İSTİSNASIZ)

1. **Tüm Sütunlarda Sıkı Veri Doğrulama Anayasası:**
   - Alan **zorunluysa (`is_required`)**: Boş bırakılamaz **ve** mutlaka izinli listede/geçerli formatta olmalıdır.
   - Alan **zorunlu değilse**: Boş bırakılabilir; **ancak herhangi bir değer girildiyse veya Excel'den yüklendiyse mutlaka izinli listede/geçerli formatta olmalıdır.** Geçersiz değer sessizce kaydedilemez ve onaya gönderilemez.
   - Kapsanan tüm kısıtlı tipler: `year`, `select`, bağımsız `master_data`, bağlı (cascading) `master_data`, `user_list` (`excluded_user_ids` + `filter_by_user_group`), `number`, `date`.

2. **Eşleşmeyen / Geçersiz Veri Politikası (Excel Yükleme & Panodan Yapıştırma):**
   - İzinli listede olmayan (`year`, `select`, `master_data`, `user_list`), üst seçimiyle (`ÜLKE -> ŞEHİR`, `İŞYERİ -> GRAMAJ` vb.) eşleşmeyen veya formatı bozuk (`number`, `date`) hiçbir değer **hücreye yazılmaz**.
   - Bu hücreler **boş bırakılır (`''`)**, tabloda kırmızı vurgulanır ve kullanıcıya açılan doğrulama uyarısı penceresinde (`unmatchedDropdowns`) gerekçesiyle bildirilir.

3. **Önizleme (`/show`), Düzenleme (`/edit`) ve Onaya Gönder Eşlenikliği:**
   - `/edit` ve `/show` üzerinden yapılan `Onaya Gönder` (`submit`) işlemleri **birebir aynı backend doğrulama motorunu** (`FormEntryS::validateRowsForSubmission()`) kullanır.
   - Eski taslakta şablon dışı kalmış geçersiz bir değer (ör. şablonda yalnızca `2027` tanımlıyken DB'de `2026` kalması) varsa:
     - `/edit` açılışında gizlice hafızada saklanıp normal gibi görünmez; kırmızı hata vurgusu + açıklayıcı metin (`"2026 (Geçersiz - Değiştirin)"`) ile gösterilir.
     - Kullanıcı düzeltene kadar hem `/edit` hem `/show` üzerinden **Onaya Gönder** engellenir.

4. **Koşullu Pasif Alan & "Hayalet Veri" Engeli:**
   - Koşullu pasiflik (`is_disabled_on_condition`) ve hesaplama (`is_calculated`) kontrolleri **sütun sırasından bağımsız** olmalıdır (ör. 10. sütundaki `#17 TOPLAM TESLİMAT MİKTARI`, 13. sütundaki `#20 İŞYERİ = LEVHA` değerine göre pasifleşiyorsa Excel import ve yapıştırmada önce satırın tüm ham sütunları okunur ve bağımsız alanlar normalize edilir, ardından pasiflik temizliği uygulanır).
   - Kullanıcı `/edit`'te koşul sütununu değiştirdiğinde yeni pasifleşen hücreler anında boşaltılır; backend `FormEntryS::saveEntry()` de kayıt anında pasif/koşullu pasif hücrelerdeki eski verileri temizler.

5. **Türkçe Karakter & Sayısal Ayraç Hassasiyeti:**
   - Metin karşılaştırmalarında (`FormEntryS`, `FormEntryC`, `create.blade.php`) Unicode NFC, `İ/I/ı/i` güvenli Türkçe küçük harf dönüşümü ve görünmez boşluk (`NBSP \u00A0`, `ZWSP \u200B-\u200D`, `BOM \uFEFF`) temizliği zorunludur.
   - `master_data` gramaj/ölçü eşleşmesinde `11,6`, `11,60`, `11.6`, `11,6 gr` korunur; `number` ve sayısal aramalarda binlik nokta (`3.125`, `3.125,47`) bozulmaz. Sayısal alanlarda tek `'-'` karakteri boş kabul edilir.

6. **Parçalı vs. Tek Parça Karşılıklı Kilit:**
   - Bölümlenmiş (`partitioned`) form şablonlarında aynı kullanıcı aynı form için hem tüm işyerlerini kapsayan **tek parça** hem de **parçalı** veri girişi başlatamaz; aktif diğer mod varsa backend ve frontend engel uygular.

7. **Taslak Yönetimi, Boş Durum & Yönetici Görünümü:**
   - Kayıt durumu `draft` (Taslak) ise önizleme/detay ekranında da **Taslağı Sil** butonu sunulur.
   - Listeleme veya detay ekranında henüz veri girişi yoksa sayfa hatalıymış gibi boş bırakılmaz; açık bilgilendirme mesajı gösterilir.
   - Yönetici ekranlarındaki gruplandırmalar varsayılan olarak **kapalı (collapsed)** gelir.

8. **Yetki & Rol İzolasyonu:**
   - Form şablonlarına erişimi olmayan roller (`form_templates` yetkisi olmayanlar) bu menü/işlemlere 403/yetki engeliyle kapalı tutulur; `user_list` alanlarında `excluded_user_ids` ve `getUserScope()` sınırları Excel/yapıştırma dahil her yolda zorunludur.

9. **Yüksek Satırlı Tablo Performansı (700–1000+ Satır):**
   - `/create` ve `/edit` ekranları **tek kaydırılabilir sayfa** olarak çalışır (sayfalama butonlarına bölünmez).
   - 34 satırlık **slot-recycled virtual pool** mimarisi korunur; 775+ satırda DOM şişmesi (LCP/INP düşüşü) veya yatay/dikey kaydırmada yeniden render donması yaşatacak değişiklik yapılmaz.

---

## 3. PROJE MODÜLER KURALLARI VE UZMAN AJANLAR
- **Detay Teknik Kural Dosyası:** `.agents/rules/hedefler-veri-girisi-ve-excel.md`
- **Uzman Denetçi Ajan:** `hedefler-veri-girisi-denetci` (`.agents/agents/hedefler-veri-girisi-denetci.md`)
- **Uzman Geliştirici Ajan:** `hedefler-form-developer` (`.agents/agents/hedefler-form-developer.md`)
