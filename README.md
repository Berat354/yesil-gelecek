# Yeşil Gelecek

PHP 8 ve MySQL ile hazırlanmış, yönetim paneli bulunan tarım web sitesi.

## Gereksinimler

- PHP 8.0 veya üzeri; `pdo_mysql`, `fileinfo` ve `mbstring` eklentileri etkin olmalı
- Hava durumu için PHP'de `allow_url_fopen` ve HTTPS/SSL desteği açık olmalı
- MySQL 8.0 veya uyumlu MariaDB
- Apache kullanıyorsanız `.htaccess` dosyalarını etkinleştirin
- İnternet bağlantısı: Bootstrap ve başlangıç ürün fotoğrafları CDN üzerinden yüklenir

## Kurulum

1. Projeyi bir PHP sunucusunun belge köküne yerleştirin. Geliştirme sırasında proje klasöründe PHP'nin yerel sunucusunu kullanabilirsiniz.
2. MySQL sunucusunu başlatın ve PowerShell'de proje klasöründen veritabanı tablolarını/örnek ürünleri oluşturun:

   ```powershell
   mysql -u root -p --default-character-set=utf8mb4 -e "source .\database.sql"
   ```

3. Uygulama için ayrı bir MySQL kullanıcısı oluşturun. Aşağıdaki SQL'de güçlü ve benzersiz bir parola belirleyip SQL'i MySQL yönetici hesabıyla çalıştırın:

   ```sql
   CREATE USER 'yesil_gelecek_app'@'localhost' IDENTIFIED BY 'BURAYA_GUCLU_BIR_VERITABANI_PAROLASI';
   GRANT SELECT, INSERT, UPDATE, DELETE ON yesil_gelecek.* TO 'yesil_gelecek_app'@'localhost';
   ```

4. PHP sunucusunu başlatmadan önce bağlantı ayarlarını ortam değişkenleri olarak tanımlayın. Parolanızı kaynak koduna veya paylaşılan bir dosyaya koymayın:

   ```powershell
   if (-not (Test-Path .\config.php)) { Copy-Item .\config.example.php .\config.php }
   $env:DB_HOST = "127.0.0.1"
   $env:DB_PORT = "3306"
   $env:DB_NAME = "yesil_gelecek"
   $env:DB_USER = "yesil_gelecek_app"
   $env:DB_PASS = Read-Host "MySQL uygulama kullanıcısı parolası"
   ```

   Ortam değişkenleri yalnızca geçerli PowerShell oturumu için tanımlıdır. Apache, IIS veya başka bir kalıcı sunucuda aynı değişkenleri PHP işlemi için sunucu yapılandırmasında tanımlayın. `config.php` yerel yapılandırma dosyasıdır ve `.gitignore` tarafından Git dışında tutulur; `config.example.php` gizli bilgi içermez ve yeni kurulumlarda şablon olarak kullanılabilir. `DB_USER` ve `DB_PASS` ayarlanmadığında uygulama bağlantıyı başlatmaz.

5. PHP'nin gerekli eklentilerini doğrulayın:

   ```powershell
   php -m
   ```

   Çıktıda `PDO`, `pdo_mysql`, `fileinfo` ve `mbstring` bulunmalıdır.

6. İlk yönetici hesabını oluşturun. Komut parola istemez; güçlü, rastgele bir ilk giriş parolası üretir, yalnızca `password_hash` ile özetini veritabanına kaydeder ve parolayı terminalde bir kez gösterir:

   ```powershell
   php .\scripts\create_admin.php admin
   ```

   Gösterilen parolayı hemen bir parola yöneticisine kaydedin; tekrar gösterilmez. Kurulum betiği yalnızca `admins` tablosu boşsa çalışır, eşzamanlı kurulumları kilitle korur ve web isteğiyle çalıştırılamaz. İlk yönetici eklendikten sonra betik yeniden çalıştırılamaz; normal kullanıcı kayıt sayfası yönetici hesabı oluşturmaz. Mevcut bir veritabanında zaten yönetici varsa bu komut yeni hesap eklemez. Varsayılan yönetici hesabı ya da kod içine yazılmış bir parola yoktur.

7. Projeyi yerel geliştirme sunucusunda açın:

   ```powershell
   php -S localhost:8000
   ```

   Ana siteye `http://localhost:8000` adresinden ulaşın. Bu adres kayıt, kullanıcı girişi, ürünler ve genel site için giriş noktasıdır. Giriş yaptıktan sonra Tarım Kontrol Paneli açılır; yönetici girişi `http://localhost:8000/admin/login.php` adresindedir. Bu yerel sunucu yalnızca geliştirme içindir; internete açık üretim sunucusunda Apache/Nginx ve HTTPS kullanın.

## Yapılandırma

Veritabanı bağlantısı, Git dışında tutulan yerel `config.php` dosyasındadır; sunucu bilgileri `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` ve `DB_PASS` ortam değişkenlerinden alınır. GitHub'a `config.php` yerine gizli bilgi içermeyen [config.example.php](./config.example.php) eklenir. `scripts/create_admin.php` yalnızca ilk yönetici kurulumuna mahsustur ve `admins` tablosunda kayıt varken yeni yönetici eklemez.

Yönetici parolası unutulursa, proje klasöründeki PowerShell'den mevcut hesabı güvenli biçimde sıfırlayın:

```powershell
php .\scripts\reset_admin_password.php admin
```

Betiği yalnızca komut satırında çalıştırın. Hesabı bulduktan sonra `SIFIRLA` onayı ister; yalnızca o yönetici kaydının parola özetini değiştirir, hesabı silmez veya yeni hesap oluşturmaz. Yeni, rastgele parola terminalde bir kez gösterilir; hemen parola yöneticisine kaydedip `/admin/login.php` adresinde kullanın. Bu işlem mevcut hesabın veritabanındaki parola özetini günceller.

Yönetici panelinde ürün ekleme, düzenleme, ana sayfada gösterme ve silme işlemleri; iletişim mesajlarını görüntüleme ve silme işlemleri bulunur. Ürün görselleri yalnızca JPG, PNG veya WEBP olarak, en fazla 3 MB boyutunda kabul edilir. Sunucunun `uploads` klasörüne yazma izni olmalıdır. Apache yapılandırmasında `.htaccess` kuralları etkin olmalı; Nginx kullanılıyorsa `uploads` altında PHP çalıştırılması ve `config.php`, SQL dosyaları ile `scripts/` ve `includes/` dizinlerine doğrudan erişim ayrıca sunucu yapılandırmasında engellenmelidir.

## Mesaj merkezi

Site içi mesaj sahipliği ve yanıt bildirimleri için `database.sql`, `database_migration_user_accounts.sql` ve `database_migration_message_center.sql` uygulanmış olmalıdır. Son olarak mevcut kayıtları silmeden `messages` tablosuna isteğe bağlı kullanıcı ilişkisi ve yanıt okundu zamanını ekleyen migration'ı, `yesil_gelecek` veritabanında bir MySQL yönetici hesabıyla çalıştırın:

```powershell
mysql -u root -p --default-character-set=utf8mb4 -D yesil_gelecek -e "source .\database_migration_message_ownership.sql"
```

Giriş yapmış kullanıcıların iletişim formundan gönderdiği mesajlar hesaplarına bağlanır. Yönetici yanıtı `admin/messages.php` üzerinden veritabanına kaydeder; kullanıcı yanıtı ana sayfanın üst menüsündeki **Mesajlarım** bölümünde ve okunmamış yanıt sayacıyla görür. E-posta, SMTP veya PHPMailer kullanılmaz.

Giriş yapmamış ziyaretçiler mesaj göndermeden önce giriş yapmalı veya hesap oluşturmalıdır. Eski konuk mesajları `user_id` değeri boş olarak kalır ve yalnızca yönetici tarafından görülebilir. Bu kayıtlar e-posta adresine bakılarak kullanıcı hesabına otomatik bağlanmaz; e-posta doğrulaması olmadan bu işlem başka bir kişinin mesajlarını açığa çıkarabilir. Eski konuk mesajlarına verilen yanıtlar da hesapla ilişkilendirilmediği için kullanıcı panelinde gösterilmez.

AI yanıt taslağı için sunucu ortamında `AI_API_KEY` tanımlayın. İsteğe bağlı `AI_API_URL` (varsayılan OpenAI uyumlu HTTPS Chat Completions adresi) ve `AI_MODEL` (varsayılan `gpt-4o-mini`) ayarlanabilir. API anahtarı sunucuda kalır. Yönetici taslağı açıkça istediğinde yalnızca mesajın konusu ve metni yapılandırılmış AI servisine gönderilir; anahtar veya geçerli HTTPS adresi yoksa özellik kullanılamaz olarak gösterilir ve sahte yanıt üretilmez. AI yanıtı yönetici onayı olmadan kullanıcıya yayımlanmaz.

Üretim ortamında veritabanını düzenli yedekleyin, HTTPS kullanın ve PHP hata ayrıntılarının ziyaretçilere gösterilmediğinden emin olun.

## Akıllı tarım özellikleri

Mevcut verileri silmeden yeni tabloları oluşturmak ve altı bitkinin bakım rehberini eklemek için proje klasöründe şu migration'ı bir MySQL yönetici hesabıyla çalıştırın:

```powershell
mysql -u root -p --default-character-set=utf8mb4 -D yesil_gelecek -e "source .\database_migration_smart_farming.sql"
```

Uygulama bu migration'ı kendiliğinden çalıştırmaz. Bitki bakım rehberi ve sulama takibi `smart-farming.php` sayfasındadır. Takip kayıtları aynı tarayıcıda 1 yıl saklanan, `HttpOnly` ve `SameSite=Lax` çerezle oturuma bağlanır; veritabanında çerezin kendisi değil SHA-256 özeti tutulur. Tarayıcı verileri/çerezi silinirse veya başka bir cihaz kullanılırsa bu hesapsız takip listesine erişilemez.

Hava durumu `/api/weather.php` üzerinden Open-Meteo'nun coğrafi arama ve 7 günlük tahmin servislerini kullanır. PHP sunucusunun internete çıkabilmesi gerekir; servis verisi alınamazsa hata gösterilir, örnek hava verisi üretilmez. Ekim takvimi ve bakım notları genel bilgilendirmedir; bölgesel iklim, çeşit ve toprak koşullarına göre uyarlayın.

## Kullanıcı hesapları

Normal kullanıcı kayıt ve giriş sistemi için önce yukarıdaki akıllı tarım migration'ını, ardından kullanıcı hesabı migration'ını uygulayın. Bu migration mevcut ürün, yönetici, mesaj veya sulama kayıtlarını silmez:

```powershell
mysql -u root -p --default-character-set=utf8mb4 -D yesil_gelecek -e "source .\database_migration_user_accounts.sql"
```

Kayıt ve giriş ana sitedeki gezinme ve renkleri kullanır; kullanıcı girişi tamamlanınca `/farm-dashboard.php` açılır. Yönetici girişi `/admin/login.php` adresinde ve `admins` tablosunda kalır. Kullanıcı parolaları `password_hash` ile saklanır. Sulama kayıtları `users` tablosundaki kullanıcı kimliğine bağlanır; giriş yapmayanlar bakım rehberi ve hava durumunu görebilir ancak kişisel sulama takibi yapamaz. Eski, hesapsız sulama kayıtları ilk girişte yalnızca aynı tarayıcıdaki geçerli takip çerezi varsa giriş yapan hesaba bağlanır.

## Akıllı Tarım Kontrol Paneli

Kullanıcı hesabıyla giriş yaptıktan sonra ana sayfadaki **Tarım Kontrol Paneli** bağlantısı `farm-dashboard.php` sayfasını açar. Panel, ortak Yeşil Gelecek üst menüsünü kullanır; tarla yönetimi menüsü panel içi bölümlere gider. Panelin kullanıcı ve tarla veritabanı tabloları için migration'ları şu sırayla uygulayın:

1. Yukarıdaki `database_migration_smart_farming.sql` ve `database_migration_user_accounts.sql` dosyalarını, README'deki sırayla çalıştırın.
2. `farms` tablosunu ve tarla kayıtlarını oluşturan önceki panel migration'ını çalıştırın:

   ```powershell
   mysql -u root -p --default-character-set=utf8mb4 -D yesil_gelecek -e "source .\database_migration_farm_dashboard.sql"
   ```

3. Son olarak tarla blokları, analizler, harita konumu ve sulama kontrol kayıtları için yeni migration'ı çalıştırın:

   ```powershell
   mysql -u root -p --default-character-set=utf8mb4 -D yesil_gelecek -e "source .\database_migration_field_control.sql"
   ```

Tarla blokları, çizilen GeoJSON sınırları, manuel analizler, sulama ayarları, takvim kayıtları ve demo çalıştırmaları MySQL'de, kullanıcıya ait tarla kimliği üzerinden saklanır. Uydu altlığı Esri World Imagery harita servisidir; haritada Esri kaynak atfı gösterilir ve harita/Leaflet CDN'leri için internet bağlantısı gerekir. Gerçek koordinat kaydedilmemişse Konya merkezli temsili görünüm ve örnek bloklar **DEMO** etiketiyle gösterilir; demo sınırları veritabanına yazılmaz. Kullanıcı uydu haritasında konumu seçip kaydettikten sonra kendi blok sınırlarını çizebilir.

Toprak nemi, toprak/hava sıcaklığı, hava nemi, pH ve N-P-K değerleri yalnızca manuel ölçüm olarak kaydedilir; fiziksel sensör bağlı değildir. Hava tahmini kayıtlı şehir için Open-Meteo'dan alınır. Sulama modu, süre, hacim ve zaman ayarları veritabanında saklanır. Fiziksel pompa/vanaya komut gönderilmez: **Güvenli demo başlat** sadece demo kaydı oluşturur; kullanıcı ayrıca sahada tamamladığı manuel sulamayı geçmişe kaydedebilir. Zamanlanmış plan takvime kaydedilir fakat kendiliğinden çalışmaz. Otomatik sulama için ayrıca donanım ve güvenli, yapılandırılmış bir zamanlayıcı entegrasyonu gerekir. Öneriler tarla kayıtları ve hava tahminine dayalı kural tabanlı hatırlatmalardır; bu kurulumda harici bir yapay zekâ modeli yoktur ve öneriler profesyonel teşhis yerine geçmez.
