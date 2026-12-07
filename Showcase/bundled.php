<?php

declare(strict_types=1);

/**
 * MegaforBB ile birlikte gelen eklenti ve temaların Vitrin kayıtları (2026_10_05_000003 migrasyonu okur).
 * real_screenshot: temanın screenshot.png dosyasını kapak yap (RetroDSG/humanizer'daki dosya default'un kopyası, bu yüzden yalnız default).
 * dir: proje köküne göre kaynak dizin (zip buradan üretilir; zip kökü dizin adıdır).
 * Yeni bir paketli kaynak eklemek: buraya girdi ekleyin + yeni (tarihli) bir migrasyon yazın; eskisini değiştirmeyin.
 * Sahte veri yok: indirme/puan/yorum sayaçları sıfırdan başlar.
 */
return [
    [
        'slug' => 'idea-panosu', 'type' => 'plugin', 'dir' => 'Inc/Plugin/Idelist', 'category' => 'eklenti-topluluk', 'featured' => true,
        'title' => 'İdea Panosu',
        'summary' => 'Üyelerin özellik isteği paylaşıp oy verdiği, yönetimin durum takibi yaptığı fikir panosu.',
        'colors' => ['#2563eb', '#06b6d4'],
        'features' => ['Üye başına oylama (+ / −)', 'Yönetilebilir durumlar ve kategoriler', 'Yorumlar ve yönetici notları', 'Onay modu ve sabitleme', 'Site araması ve üye profili entegrasyonu', 'Tamamlanma notu ve bağlantısı'],
        'description' => "İdea Panosu, topluluğunuzun \"şunu da ekleyin\" taleplerini düzenli bir yerde toplar. Üyeler fikir paylaşır, diğer üyeler oy verir; yönetim her fikre durum atayarak (planlandı, geliştiriliyor, tamamlandı…) topluluğa neler yaptığını gösterir.\n\nDurumlar ve kategoriler yönetim panelinden tamamen özelleştirilebilir. Tamamlanan fikirlere not ve bağlantı (ör. değişiklik günlüğü) eklenebilir. Yeni fikirlerin onaydan geçmesi istenebilir, olumsuz oy kapatılabilir.\n\nEklenti site aramasına ve üye profiline entegre olur; kaldırıldığında veriler silinmez.",
        'docs' => "KURULUM\n1. Eklenti MegaforBB ile birlikte gelir: Inc/Plugin/Idelist.\n2. Yönetim → Araçlar → Eklentiler bölümünden \"İdea Panosu\"nu etkinleştirin.\n3. Üyeler panoyu /idelist adresinde görür.\n\nYÖNETİM\nYönetim → Eklentiler → İdelist Yönetimi: istekler, durumlar, kategoriler ve ayarlar sekmeleri.\n\nAYARLAR\n- Anonim görüntüleme, olumsuz oy, oy sayılarının gösterimi\n- Kullanıcı başına oy limiti (0 = sınırsız)\n- Yeni isteklerin onay gerektirmesi\n\nVERİ\nTablolar: ideas, idea_categories, idea_comments, idea_votes, idelist_settings. Eklenti kaldırılsa da veriler korunur.",
    ],
    [
        'slug' => 'ai-otomatik-yanit', 'type' => 'plugin', 'dir' => 'Inc/Plugin/AiAutoReply', 'category' => 'eklenti-topluluk', 'featured' => false,
        'title' => 'AI Otomatik Yanıt',
        'summary' => 'Yeni açılan konulara "AI Asistan" kullanıcısıyla OpenAI üzerinden otomatik yanıt üretir.',
        'colors' => ['#7c3aed', '#ec4899'],
        'features' => ['Yeni konulara otomatik yanıt', 'Kuyruk tabanlı işleme (bekliyor / işleniyor / bitti / hata)', 'Token korumalı worker adresi', 'OpenAI API anahtarı yönetim panelinden', 'Cron ile tetiklenebilir'],
        'description' => "AI Otomatik Yanıt, yeni açılan konulara \"AI Asistan\" kullanıcısı adına bir ilk yanıt üretir; böylece soruların yanıtsız kalma süresi kısalır.\n\nİşler bir kuyruğa alınır ve bir worker adresi aracılığıyla işlenir; bu sayede konu açma isteği yapay zekâ yanıtını beklemez. Worker adresi token ile korunur ve cron ile çağrılabilir.\n\nÇalışması için kendi OpenAI API anahtarınız gerekir; anahtar veritabanında ayar olarak saklanır, eklenti dosyalarında anahtar yoktur.",
        'docs' => "KURULUM\n1. Eklenti Inc/Plugin/AiAutoReply dizininde gelir.\n2. Yönetim → Araçlar → Eklentiler'den etkinleştirin.\n3. Yönetim → Eklentiler → AI Otomatik Yanıt sayfasında OpenAI API anahtarınızı girin ve ayarları kaydedin.\n\nWORKER\nKuyruğu işlemek için yönetim sayfasında gösterilen worker adresini (/ai-auto-reply/worker/{token}) düzenli aralıklarla (cron) çağırın.\n\nNOTLAR\n- API kullanımı OpenAI tarafından ücretlendirilir.\n- Anahtarı kimseyle paylaşmayın; eklenti dosyalarına yazmayın.",
    ],
    [
        'slug' => 'veri-aktarimi', 'type' => 'plugin', 'dir' => 'Inc/Plugin/Import', 'category' => 'eklenti-yonetim', 'featured' => false,
        'title' => 'Veri Aktarımı',
        'summary' => 'XenForo, MyBB ve MegaforBB forumlarından üye, forum, konu ve mesajları adım adım aktarır.',
        'colors' => ['#0f766e', '#22c55e'],
        'features' => ['XenForo, MyBB ve MegaforBB kaynakları', 'Adım adım, kesintiye dayanıklı aktarım', 'Eski ID eşleme (IdMapper)', 'BBCode içerik dönüştürme', 'İş bitince devre dışı bırakılabilir'],
        'description' => "Veri Aktarımı, başka bir forum yazılımından MegaforBB'ye geçişi kolaylaştırır. XenForo, MyBB ve başka bir MegaforBB kurulumundan üyeleri, forumları, konuları ve mesajları adım adım aktarır.\n\nTek seferlik bir iş olduğu için çekirdekten çıkarıldı: ihtiyaç duyduğunuzda etkinleştirin, aktarım bitince devre dışı bırakın. İçe aktarılan içeriğin BBCode çözümleyicisi çekirdekte kaldığı için eklenti kapalıyken de eski içerik doğru görünür.",
        'docs' => "KURULUM\n1. Eklenti Inc/Plugin/Import dizininde gelir ve varsayılan olarak kapalıdır.\n2. Yönetim → Araçlar → Eklentiler'den etkinleştirin.\n3. Yönetim → Araçlar altında Veri Aktarımı sayfasını açın.\n\nKULLANIM\n- Kaynak türünü seçin (XenForo / MyBB / MegaforBB) ve kaynak veritabanı bilgilerini girin.\n- Adımları sırayla çalıştırın; her adım ilerlemeyi kaydeder.\n\nÖNEMLİ\n- Başlamadan önce hedef sitenin yedeğini alın.\n- Aktarım bitince eklentiyi devre dışı bırakın.",
    ],
    [
        'slug' => 'sistem-sifirlama', 'type' => 'plugin', 'dir' => 'Inc/Plugin/Reset', 'category' => 'eklenti-yonetim', 'featured' => false,
        'title' => 'Sistem Sıfırlama',
        'summary' => 'Forum içeriğini (konular, mesajlar, üyeler) tamamen siler. Tehlikeli araç: yalnızca gerektiğinde etkinleştirin.',
        'colors' => ['#b91c1c', '#f97316'],
        'features' => ['Forum içeriğini toplu temizler', 'Varsayılan olarak kapalı gelir', 'Test/demonstrasyon kurulumları için', 'Etkinleştirmeden önce yedek uyarısı'],
        'description' => "Sistem Sıfırlama, forum içeriğini (konular, mesajlar, üyeler vb.) tamamen silen bir bakım aracıdır. Test ve demo kurulumlarını temiz duruma getirmek için düşünülmüştür.\n\nDİKKAT: İşlem geri alınamaz. Tehlikeli olduğu için çekirdekten çıkarıldı ve varsayılan olarak kapalıdır; yalnızca gerektiğinde etkinleştirin, işiniz bitince devre dışı bırakın. Canlı sitede kullanmadan önce mutlaka yedek alın.",
        'docs' => "KURULUM\n1. Eklenti Inc/Plugin/Reset dizininde gelir ve varsayılan olarak kapalıdır.\n2. Yönetim → Araçlar → Eklentiler'den yalnızca ihtiyaç duyduğunuzda etkinleştirin.\n\nKULLANIM\nEtkinleştirdikten sonra yönetim panelindeki Sistem Sıfırlama sayfasındaki yönergeleri izleyin.\n\nUYARI\n- İşlem geri alınamaz; önce veritabanı ve dosya yedeği alın.\n- Canlı sitede etkin bırakmayın.",
    ],
    [
        'slug' => 'vitrin-eklentisi', 'type' => 'plugin', 'dir' => 'Inc/Plugin/Showcase', 'category' => 'eklenti-topluluk', 'featured' => false,
        'title' => 'Vitrin',
        'summary' => 'Çekirdek, tema ve eklenti paylaşım mağazası: yorum, puan, tepki ve indirme şartları.',
        'colors' => ['#4338ca', '#a855f7'],
        'features' => ['Çekirdek / tema / eklenti paylaşımı', 'Yorum, 1-5 puan ve tepkiler', 'İndirme şartı: tepki, yorum veya satın alma', 'Forum puanı ile ücretli satış', 'Onay kuyruğu ve raporlama', 'Özel (herkese kapalı) dosya deposu'],
        'description' => "Vitrin, MyBB, SMF ve XenForo'daki kaynak yöneticisi (resource manager) benzeri bir paylaşım mağazasıdır. Üyeler çekirdek, tema ve eklenti paylaşır; kapak, ekran görüntüleri, paket dosyası, açıklama ve döküman zorunludur.\n\nİndirme; giriş, tepki, yorum ya da satın alma şartına bağlanabilir. Ücretli kaynaklar forum puanıyla, satıcı onaylı manuel siparişle veya harici satış bağlantısıyla satılabilir. Her yeni sürüm yayından önce incelenir.",
        'docs' => "KURULUM\nEklenti Inc/Plugin/Showcase dizininde gelir; tablolar güncelleme migrasyonlarıyla oluşur. Yönetim → Araçlar → Eklentiler'den etkinleştirin. Vitrin /vitrin adresindedir.\n\nYÖNETİM\nYönetim → Eklentiler → Vitrin Yönetimi: onay kuyruğu, kategoriler, ayarlar, siparişler ve raporlar.\n\nİZİNLER\nshowcase.view, submit, sell, download, download_bypass, review, moderate, manage.\n\nGÜVENLİK\nPaket dosyaları Content/storage/showcase/files altında, web kökü dışında tutulur ve yalnızca indirme denetleyicisi üzerinden, şart sağlanınca sunulur.",
    ],
    [
        'slug' => 'megaforbb-default-tema', 'real_screenshot' => true, 'type' => 'theme', 'dir' => 'Inc/Template/frontend/default', 'category' => 'tema-genel', 'featured' => true,
        'title' => 'MegaforBB Default',
        'summary' => 'Tailwind tabanlı varsayılan tema: modern, hızlı ve Stil özellikleri ile renkleri panelden değiştirilebilir.',
        'colors' => ['#206bc4', '#1f2937'],
        'features' => ['Tailwind tabanlı modern arayüz', 'Stil özellikleri: renk, yuvarlaklık, yazı tipi', 'Mobil uyumlu', 'Tüm çekirdek sayfalar ve modüller desteklenir', 'Güncellemelerde ayarlar korunur'],
        'description' => "MegaforBB Default, çekirdekle birlikte gelen varsayılan ön yüz temasıdır. Tailwind tabanlıdır; mobil uyumlu, hızlı ve sade bir tasarım sunar.\n\nYönetim → Görünüm → Stil özellikleri sayfasından ana renk, başlık/menü/alt bilgi renkleri ve köşe yuvarlaklığı şablon düzenlemeden değiştirilebilir. Değerler tema başına saklanır ve tema güncellemelerinde korunur.",
        'docs' => "KURULUM\nTema Inc/Template/frontend/default dizininde gelir ve varsayılan olarak etkindir. Başka bir tema kullanıyorsanız Yönetim → Görünüm → Temalar'dan seçin.\n\nÖZELLEŞTİRME\nYönetim → Görünüm → Stil özellikleri: renkler, köşe yuvarlaklığı ve yazı tipi. Tek tek veya toplu varsayılana dönebilirsiniz.\n\nGELİŞTİRİCİLER\nŞablonlar views/ altında Twig olarak, varlıklar assets/ altındadır; stil özellikleri theme.json içinde tanımlıdır.",
    ],
    [
        'slug' => 'forum-2014-tema', 'type' => 'theme', 'dir' => 'Inc/Template/frontend/forum2014', 'category' => 'tema-genel', 'featured' => false,
        'title' => 'Forum 2014',
        'summary' => '2012-2018 dönemi klasik yazılım forumu görünümü: mavi başlık, sekmeli menü, düz listeler.',
        'colors' => ['#1e5799', '#7db9e8'],
        'features' => ['Mavi başlık çubuğu ve sekmeli menü', 'Düz düğüm listeleri', 'Solda kullanıcı bilgili mesajlar', '20 Stil özelliği ile özelleştirme', 'Default ile aynı alt bilgi blokları'],
        'description' => "Forum 2014, 2012-2018 arasındaki klasik yazılım forumu görünümünü yeniden yaratır: mavi başlık çubuğu, sekmeli menü, düz konu listeleri ve solda kullanıcı bilgili mesaj kutuları.\n\n20 Stil özelliği (sayfa arka planı, yüzey, başlık degradesi vb.) yönetim panelinden değiştirilebilir. Alt bilgi, default tema ile aynı bilgi bloklarını (hakkında, hızlı bağlantılar, istatistikler, çevrimiçi üyeler) 2014 görünümünde sunar.",
        'docs' => "KURULUM\nTema Inc/Template/frontend/forum2014 dizininde gelir. Yönetim → Görünüm → Temalar'dan \"Forum 2014\"ü etkinleştirin.\n\nÖZELLEŞTİRME\nYönetim → Görünüm → Stil özellikleri sayfasında etkin tema için 20 özelliği düzenleyebilirsiniz.\n\nNOT\nTema, default işaretlemesini kullanan makale, profil, ayar ve giriş sayfalarını da 2014 görünümüne uyarlar.",
    ],
    [
        'slug' => 'iluzyon-tema', 'real_screenshot' => true, 'type' => 'theme', 'dir' => 'Inc/Template/frontend/iluzyon', 'category' => 'tema-genel', 'featured' => true,
        'title' => 'İlüzyon',
        'summary' => 'Hack ve güvenlik toplulukları için 2018-22 Invision tarzı koyu tema: neon yeşil/camgöbeği vurgular, terminal esintili başlıklar, simgeli kategori kartları.',
        'colors' => ['#0a0e13', '#00ffa3'],
        'features' => ['Koyu, neon vurgulu 2018-22 forum görünümü', 'Invision tarzı kategori kartları ve sayaçlı forum satırları', 'Hack temalı simgeler ve terminal esintili başlıklar', 'Forum 2014 özelliklerinin tamamı (postbit, konu listesi, sekmeli menü)', '23 Stil özelliği ile özelleştirme', 'Eklenti sayfaları (Blog, Vitrin, Bildirimler) koyu temaya uyumlu'],
        'description' => "İlüzyon, hack ve güvenlik forumları için tasarlanmış koyu bir temadır. 2018-2022 döneminin Invision tarzı arayüzünü yeniden yaratır: yuvarlak köşeli kategori kartları, büyük sayaçlı forum satırları, simgeli bölüm başlıkları ve sekmeli ana menü.

Neon yeşil ve camgöbeği vurgular, terminal esintili mono başlıklar, kod bloklarında terminal görünümü ve ince ızgara zemin ile siber güvenlik topluluklarına uygun bir hava verir.

Tema, Forum 2014 temasının tüm özelliklerini taşır (solda kullanıcı bilgili mesajlar, konu listesi, Son Olaylar, kenar çubuğu blokları, alt bilgi) ve Blog, Vitrin, Makaleler ve Bildirimler gibi sayfaları da koyu görünüme uyarlar. 23 stil özelliği yönetim panelinden değiştirilebilir.",
        'docs' => "KURULUM
Tema Inc/Template/frontend/iluzyon dizininde gelir. Yönetim → Görünüm → Temalar sayfasından \"İlüzyon\"u etkinleştirin. Paketi elle kuruyorsanız iluzyon klasörünü Inc/Template/frontend/ altına kopyalayın.

ÖZELLEŞTİRME
Yönetim → Görünüm → Stil özellikleri: sayfa/kutu renkleri, bağlantı, başlık degradesi, neon parıltı (--ilz-glow), vurgu (--ilz-accent), köşe yuvarlaklığı ve yazı tipleri.

LOGO
Koyu zeminde okunaklı (açık renkli veya şeffaf) bir logo yükleyin; logo yoksa site adı terminal imleçli başlık olarak görünür.

GELİŞTİRİCİLER
Şablonlar views/ altında Twig olarak, varlıklar assets/ altındadır. Görünüm katmanı assets/css/ilz.css dosyasındadır; f14-* sınıfları Forum 2014 ile ortaktır.",
    ],
    [
        'slug' => 'thedev-tema', 'real_screenshot' => true, 'type' => 'theme', 'dir' => 'Inc/Template/frontend/thedev', 'category' => 'tema-genel', 'featured' => true,
        'title' => 'TheDev',
        'summary' => 'Geliştiriciler için GitHub esintili koyu tema: lacivert-gri zemin, keskin 1 px çizgiler, yoğun tablo benzeri listeler, sakin mavi bağlantılar.',
        'colors' => ['#0a0f18', '#5aa7ff'],
        'features' => ['Lacivert-gri koyu zemin, keskin 1 px çizgiler, 4 px köşe', 'Yoğun, taranabilir forum ve konu listeleri (sütun başlıklı)', 'GitHub tarzı altı çizgili sekmeler ve kutu başlıkları', 'GitHub kod bloğu görünümü; "/" ile aramaya odaklanma', 'Parıltı, degrade ve gölge yok: renk yalnızca anlam taşır', 'Forum 2014 özelliklerinin tamamı; 22 Stil özelliği'],
        'description' => "TheDev, ciddi geliştirici toplulukları için tasarlanmış, GitHub esintili koyu bir temadır. Lacivert-gri bir zemin üzerinde keskin 1 piksellik çizgiler, 4 piksel köşeler ve yoğun, tablo benzeri listeler kullanır; gölge, degrade ve parıltı yoktur. Renk yalnızca anlam taşır: mavi bağlantı, yeşil birincil eylem, turuncu etkin sekme, kırmızı tehlike.

Forum listesi sütun başlıklı bir tablo gibi taranır; konu sayfası GitHub issue yorumlarını andırır, kod blokları GitHub kod görünümündedir. \"/\" tuşu aramaya odaklanır.

Tema, Forum 2014 temasının tüm özelliklerini taşır (solda kullanıcı bilgili mesajlar, konu listesi, Son Olaylar, kenar çubuğu, alt bilgi) ve Blog, Vitrin, Makaleler ve Bildirimler gibi sayfaları da aynı görünüme uyarlar. Renkler ve yazı tipleri yönetim panelinden değiştirilebilir.",
        'docs' => "KURULUM
Tema Inc/Template/frontend/thedev dizininde gelir. Yönetim → Görünüm → Temalar sayfasından \"TheDev\"i etkinleştirin. Paketi elle kuruyorsanız thedev klasörünü Inc/Template/frontend/ altına kopyalayın.

ÖZELLEŞTİRME
Yönetim → Görünüm → Stil özellikleri: sayfa ve kutu renkleri, bağlantı, kenarlık, köşe yuvarlaklığı, etkin sekme çizgisi (--td-accent) ve kod yazı tipi (--td-mono).

LOGO
Koyu zeminde okunaklı (açık renkli veya şeffaf) bir logo yükleyin; logo yoksa site adı görünür.

KISAYOL
\"/\" tuşu arama kutusuna odaklanır (form alanlarında yazarken devreye girmez).

GELİŞTİRİCİLER
Şablonlar views/ altında Twig olarak, varlıklar assets/ altındadır. Görünüm katmanı assets/css/thd.css dosyasındadır; f14-* sınıfları Forum 2014 ile ortaktır.",
    ],
    [
        'slug' => 'thedev-gri-tema', 'real_screenshot' => true, 'type' => 'theme', 'dir' => 'Inc/Template/frontend/thedevgri', 'category' => 'tema-genel', 'featured' => false,
        'title' => 'TheDev Gri',
        'summary' => 'TheDev\x27in nötr gri sürümü: GitHub "dimmed" tonlarında gri zemin, keskin 1 px çizgiler, yoğun listeler.',
        'colors' => ['#1c2128', '#539bf5'],
        'features' => ['Nötr gri zemin (lacivert yok), keskin 1 px çizgiler, 4 px köşe', 'Yoğun, taranabilir forum ve konu listeleri', 'GitHub tarzı altı çizgili sekmeler ve kutu başlıkları', 'Mobilde düzgün akan Son Olaylar kartı', 'Forum 2014 özelliklerinin tamamı; 22 Stil özelliği'],
        'description' => "TheDev Gri, TheDev temasının nötr gri sürümüdür: lacivert tonlar yerine GitHub \"dimmed\" paletine yakın gri bir zemin kullanır. Keskin 1 piksellik çizgiler, 4 piksel köşeler ve yoğun, tablo benzeri listeler aynıdır; gölge, degrade ve parıltı yoktur.

İki sürüm birbirinin yerine kullanılabilir; yalnızca renk paleti farklıdır. Tüm Forum 2014 özelliklerini (solda kullanıcı bilgili mesajlar, konu listesi, Son Olaylar, kenar çubuğu, alt bilgi) taşır ve Blog, Vitrin, Makaleler, Bildirimler sayfalarını aynı görünüme uyarlar.",
        'docs' => "KURULUM
Tema Inc/Template/frontend/thedevgri dizininde gelir. Yönetim → Görünüm → Temalar sayfasından \"TheDev Gri\"yi etkinleştirin. Paketi elle kuruyorsanız thedevgri klasörünü Inc/Template/frontend/ altına kopyalayın.

ÖZELLEŞTİRME
Yönetim → Görünüm → Stil özellikleri: sayfa ve kutu renkleri, bağlantı, kenarlık, köşe yuvarlaklığı, etkin sekme çizgisi (--td-accent) ve kod yazı tipi (--td-mono).

KISAYOL
\"/\" tuşu arama kutusuna odaklanır.

NOT
Lacivert tonlu sürüm için TheDev temasına bakın.",
    ],
    [
        'slug' => 'retrodsg-tema', 'type' => 'theme', 'dir' => 'Inc/Template/frontend/RetroDSG', 'category' => 'tema-genel', 'featured' => false,
        'title' => 'RetroDSG (arşiv)',
        'summary' => '2010 nostaljisini modern cam efektleri ve dinamik tipografiyle birleştiren tema. Arşivlendi: artık güncellenmiyor.',
        'colors' => ['#334155', '#f59e0b'],
        'features' => ['2010 nostaljisi + cam efektleri', 'Dinamik tipografi', 'ARŞİV: artık güncellenmez', 'Yeni seçilemez; kullanan siteler çalışmaya devam eder'],
        'description' => "RetroDSG, 2010 nostaljisini modern cam efektleri ve dinamik tipografiyle birleştiren bir forum temasıdır.\n\nARŞİV: Tema artık güncellenmiyor; yeni seçilemez, ancak hâlâ kullanan siteler çalışmaya devam eder. Dosyaları tema dizininde durur ve Vitrin'de arşiv amacıyla yayınlanmıştır.",
        'docs' => "ARŞİV DURUMU\nBu tema arşivlenmiştir: Yönetim → Görünüm → Temalar sayfasında yalnızca hâlâ etkin olan sitelerde görünür ve yeni etkinleştirilemez.\n\nKURULUM (eski siteler için)\nPaketi Inc/Template/frontend/ dizinine açın (RetroDSG klasörü oluşur). Arşivlenmiş temalar etkinleştirilemediği için yalnızca mevcut kurulumu korumak amaçlıdır.\n\nGÜNCELLEME\nGüvenlik ve uyumluluk düzeltmesi yapılmaz; yeni sitelerde Default veya Forum 2014 önerilir.",
    ],
    [
        'slug' => 'humanizer-tema', 'type' => 'theme', 'dir' => 'Inc/Template/frontend/humanizer', 'category' => 'tema-genel', 'featured' => false,
        'title' => 'Humanizer (arşiv)',
        'summary' => '2006–2015 dönemi klasik forum görünümü: düz paneller, net kenarlıklar, sistem yazı tipleri. Arşivlendi.',
        'colors' => ['#475569', '#94a3b8'],
        'features' => ['Düz paneller ve net kenarlıklar', 'Sistem yazı tipleri (hızlı yükleme)', 'ARŞİV: artık güncellenmez', 'Yeni seçilemez; kullanan siteler çalışmaya devam eder'],
        'description' => "Humanizer, 2006–2015 dönemi klasik forum görünümünü sunar: düz paneller, net kenarlıklar ve sistem yazı tipleri.\n\nARŞİV: Tema artık güncellenmiyor; yeni seçilemez, ancak hâlâ kullanan siteler çalışmaya devam eder. Vitrin'de arşiv amacıyla yayınlanmıştır.",
        'docs' => "ARŞİV DURUMU\nBu tema arşivlenmiştir: yeni etkinleştirilemez, yalnızca hâlâ kullanan siteler için dosyaları saklanır.\n\nKURULUM (eski siteler için)\nPaketi Inc/Template/frontend/ dizinine açın (humanizer klasörü oluşur).\n\nGÜNCELLEME\nGüvenlik ve uyumluluk düzeltmesi yapılmaz; yeni sitelerde Default veya Forum 2014 önerilir.",
    ],
    [
        'slug' => 'admin-default-tema', 'type' => 'theme', 'dir' => 'Inc/Template/admin/default', 'category' => 'tema-yonetim', 'featured' => false,
        'title' => 'Admin Default',
        'summary' => 'Varsayılan yönetim paneli teması: tüm admin ekranlarının arayüzü.',
        'colors' => ['#111827', '#3b82f6'],
        'features' => ['Tüm yönetim ekranları', 'Eklenti menüleri (admin.menu) desteği', 'Sistem güncelleme ve ayar ekranları', 'Twig şablonları'],
        'description' => "Admin Default, yönetim panelinin varsayılan temasıdır. Yönetim ekranlarının tamamı (kullanıcılar, forumlar, ayarlar, sistem güncelleme vb.) bu temanın şablonlarıyla çizilir; eklentiler menüye kendi bağlantılarını ekleyebilir.",
        'docs' => "KURULUM\nTema Inc/Template/admin/default dizininde gelir ve yönetim paneli için gereklidir; kaldırmayın.\n\nGELİŞTİRİCİLER\nŞablonlar views/ altında Twig olarak, varlıklar assets/ altındadır. Eklenti şablonları kendi views/ dizinlerinden (@EklentiAdı) yüklenir.\n\nUYARI\nBu tema değiştirilirse yönetim paneli bozulabilir; değişiklik yapmadan önce yedek alın.",
    ],
    [
        'slug' => 'blog-eklentisi', 'type' => 'plugin', 'dir' => 'Inc/Plugin/Blog', 'category' => 'eklenti-topluluk', 'featured' => false,
        'title' => 'Blog',
        'summary' => 'Kategoriler, etiketler, taslak/onay/zamanlı yayın, yorum, beğeni ve RSS ile basit ve kapsamlı blog (/blog).',
        'colors' => ['#1B5E6B', '#F2C94C'],
        'features' => ['Kategori, etiket ve arşiv sayfaları', 'Taslak, onaya gönderme ve zamanlı yayın', 'Yorumlar, yanıtlar ve beğeni', 'İçindekiler, okuma süresi, ilgili yazılar', 'RSS, SEO alanları ve JSON-LD şeması', 'Ayrıntılı yönetim paneli ve sıralanabilir widget’lar'],
        'description' => "Blog, MegaforBB için basit ama kapsamlı bir blog eklentisidir. Yazılar kategorilere ve etiketlere ayrılır; yazarlar taslak kaydedebilir, onaya gönderebilir ya da ileri bir tarihe zamanlayabilir.

Okuyucular yorum yapar, yanıtlar ve beğenir; yazı sayfasında içindekiler kutusu, okuma süresi, yazar kutusu, önceki/sonraki ve ilgili yazılar bulunur. RSS yayını, site araması, üye profili ve SEO alanları (başlık, açıklama, noindex, JSON-LD) hazırdır.

Yönetim panelinde panel özeti, süzgeçli yazı listesi ve toplu işlemler, kategori/etiket yönetimi, yorum moderasyonu, ayarlar ve sürükle-bırak sıralı yan sütun widget'ları yer alır. Eklenti MegaforBB ile birlikte gelir ve ilk açıldığında örnek yazılar ekler.",
        'docs' => "KURULUM
1. Eklenti MegaforBB ile birlikte gelir: Inc/Plugin/Blog.
2. Yönetim → Eklentiler → Blog → Ayarlar bölümünden \"Blog modülü açık\" kutusunu işaretleyip kaydedin. İlk açılışta başlangıç yazıları eklenir.
3. Blog /blog adresinde yayındadır; üst menüye eklemek için Yönetim → Menüler'i kullanın.

İZİNLER
Yönetim → Gruplar ve izinler → \"Blog\": blog.write, blog.publish, blog.comment, blog.moderate, blog.manage.

VERİ
Tablolar: blog_posts, blog_categories, blog_tags, blog_post_tag, blog_comments, blog_likes, blog_settings. Eklenti kaldırılsa da veriler korunur.",
    ],
];
