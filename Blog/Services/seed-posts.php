<?php

declare(strict_types=1);

/**
 * Blog'un başlangıç yazıları (SeedService okur). Her 'batch' bir kez eklenir; yeni yazı grubu için yeni batch numarası verin
 * (bu dosyaya ekleyin, mevcut yazıları değiştirmeyin). category: kategori slug'ı; featured: öne çıkan; tags: virgülle.
 */
return [
    [
        'title' => 'MegaforBB’ye hoş geldiniz: neler sunuyor?',
        'batch' => 1,
        'category' => 'duyurular',
        'featured' => true,
        'tags' => 'megaforbb, duyuru, özellikler',
        'excerpt' => 'MegaforBB; forum, makale, dökümantasyon, fikir panosu ve vitrin gibi parçaları tek çatı altında toplayan, eklenti ve tema destekli bir forum yazılımı.',
        'body' => '<p>MegaforBB, geleneksel forum yazılımlarının güçlü yanlarını modern bir altyapıyla birleştiren, Türkiye’de geliştirilen bir forum yazılımıdır. Amaç basit: topluluğunuzu kurmak ve yönetmek için ihtiyaç duyduğunuz her şeyi tek yerde, kolayca genişletilebilir biçimde sunmak.</p>'
            . '<h2>Çekirdek özellikler</h2><ul><li>Forum, alt forum, konu ve yanıt yapısı; etiketler, önekler ve oylama</li><li>Makaleler ve dökümantasyon modülü</li><li>Kişisel mesajlar, bildirimler ve üye profilleri</li><li>Rol ve izin yönetimi: grup bazında ayrıntılı yetkiler</li><li>Moderasyon araçları, spam ve güvenlik ayarları</li></ul>'
            . '<h2>Eklentilerle büyüyen yapı</h2><p>MegaforBB’nin birçok özelliği eklenti olarak gelir; böylece yalnızca ihtiyacınız olanı açarsınız. İdea Panosu, SEO Pro, Vitrin ve bu blog modülü bunun örnekleridir. Eklentiler yönetim panelinden açılıp kapatılır, kaldırıldıklarında verileriniz silinmez.</p>'
            . '<h2>Temalar</h2><p>Birden fazla hazır tema ile gelir ve temalar sayfa geçişlerinde hızlı gezinme (sayfanın tamamını yenilemeden içeriği değiştirme) ile çalışır. Kendi temanızı da geliştirebilirsiniz.</p>'
            . '<h2>Nereden başlamalı?</h2><p>Yönetim panelinden genel ayarları, menüleri ve izinleri gözden geçirin; ardından ihtiyaç duyduğunuz eklentileri etkinleştirin. Bu blogdaki diğer yazılar güncelleme sistemi, SEO Pro, Vitrin ve eklenti geliştirme konularında size yol gösterecek.</p>',
    ],
    [
        'title' => 'Tek tıkla güvenli güncelleme: MegaforBB güncelleme sistemi nasıl çalışır?',
        'batch' => 1,
        'category' => 'rehberler',
        'featured' => false,
        'tags' => 'güncelleme, güvenlik, yönetim',
        'excerpt' => 'Yeni sürümler imzalı paketlerle gelir; indirme, doğrulama, yedekleme, uygulama ve sağlık kontrolü adım adım yapılır, sorun çıkarsa otomatik geri alınır.',
        'body' => '<p>MegaforBB’yi güncellemek için dosya göndermeniz ya da veritabanına elle dokunmanız gerekmez. Yönetim panelindeki <strong>Sistem güncelleme</strong> sayfasından tek tıkla güncellersiniz. Peki arka planda ne olur?</p>'
            . '<h2>Güncelleme adımları</h2><ol><li><strong>İndirme ve doğrulama:</strong> paket HTTPS ile indirilir, boyutu ve SHA-256 özeti kontrol edilir.</li><li><strong>Paket denetimi:</strong> her dosyanın özeti ve PHP sözdizimi, canlı sisteme dokunmadan önce doğrulanır.</li><li><strong>Bakım modu:</strong> ziyaretçiler kısa süreli bir bakım sayfası görür.</li><li><strong>Yedek:</strong> veritabanı ve değişecek dosyalar yedeklenir; son beş yedek saklanır.</li><li><strong>Uygulama:</strong> dosyalar atomik olarak değiştirilir, bekleyen veritabanı migrasyonları çalışır.</li><li><strong>Sağlık kontrolü:</strong> dosyalar ve veritabanı bağlantısı yeniden doğrulanır.</li></ol>'
            . '<h2>Güvenlik</h2><p>Sürüm bilgisi Ed25519 ile imzalıdır; forumunuz yalnızca genel anahtarı taşıdığı için güncelleme sunucusu ele geçirilse bile sahte paket yüklenemez. Yol doğrulaması, <code>.env</code>, <code>Content/</code> ve yükleme klasörlerine asla yazılmamasını garanti eder.</p>'
            . '<h2>Bir şey ters giderse?</h2><p>3 ile 6. adımlar arasında herhangi bir hata olursa dosyalar ve veritabanı yedekten otomatik olarak geri yüklenir ve bakım modu kapanır. İşlem ortasında sunucu yeniden başlasa bile, bir sonraki istek yarım kalmış güncellemeyi kendiliğinden geri alır.</p>'
            . '<h2>İpuçları</h2><ul><li>Güncellemeden önce yönetim panelindeki sürüm notlarını okuyun.</li><li>Özelleştirdiğiniz çekirdek dosyalar güncellemeyle ezilir; değişikliklerinizi tema ve eklenti katmanında yapın.</li><li>Günlük kontrol (cron) açıksa yeni sürüm olduğunda panelde uyarı görürsünüz.</li></ul>',
    ],
    [
        'title' => 'SEO Pro ile forumunuzu arama motorlarına hazırlayın',
        'batch' => 1,
        'category' => 'rehberler',
        'featured' => false,
        'tags' => 'seo, eklenti, sitemap',
        'excerpt' => 'Başlık şablonları, meta açıklamalar, robots, canonical, şema, sitemap, yönlendirmeler ve 404 izleme: SEO Pro eklentisinin sunduklarına kısa bir bakış.',
        'body' => '<p>Arama motorlarında görünür olmak, bir topluluğun büyümesinde en önemli etkenlerden biridir. SEO Pro eklentisi, forumunuzdaki her içerik türü için ayrıntılı arama motoru ayarlarını tek bir yerden yönetmenizi sağlar.</p>'
            . '<h2>Neleri yönetebilirsiniz?</h2><ul><li>Kategori, forum, alt forum, makale kategorisi, döküman bölümü ve konu türü bazında <strong>başlık şablonu</strong>, meta açıklama ve H1</li><li><strong>Robots</strong> yönergeleri (index/noindex, nosnippet…) ve canonical adres</li><li>Open Graph / Twitter kartları ve <strong>JSON-LD şema</strong></li><li>Tek bir konu, makale veya sayfa için ayrı SEO ayarı (override)</li></ul>'
            . '<h2>Devralma mantığı</h2><p>Ayarlar şu sırayla devralınır: konu, forum, üst forum, kategori, konu türü, genel. Böylece her şeyi tek tek girmeniz gerekmez; genel bir şablon yazar, istisnaları ayrıca belirlersiniz.</p>'
            . '<h2>Sitemap ve robots.txt</h2><p>Gerçek son değişiklik tarihli, noindex sayfaları dışarıda bırakan ve içerik türüne göre bölünmüş bir sitemap üretilir. robots.txt dosyasını yönetim panelinden düzenleyip test edebilirsiniz.</p>'
            . '<h2>Yönlendirmeler ve 404 izleme</h2><p>301/302/410 yönlendirme kuralları tanımlayabilir, ziyaretçilerin bulamadığı adresleri 404 günlüğünden görüp tek tıkla doğru sayfaya yönlendirebilirsiniz.</p>'
            . '<h2>Güvenlik freni</h2><p>Yerel veya test ortamlarında sayfalar otomatik olarak noindex yapılır; yanlışlıkla tüm siteyi noindex yapmanızı engelleyen onay adımı da bulunur. Canlı sitede ortam ayarınızın <code>Production</code> olduğundan emin olun.</p>',
    ],
    [
        'title' => 'Vitrin: tema, eklenti ve çekirdek paylaşım merkezi',
        'batch' => 1,
        'category' => 'duyurular',
        'featured' => false,
        'tags' => 'vitrin, eklenti, tema',
        'excerpt' => 'Üyelerin tema ve eklenti paylaştığı, yorum ve puan verdiği, ücretsiz ya da ücretli kaynaklar sunabildiği Vitrin modülünü tanıyın.',
        'body' => '<p>Vitrin, MegaforBB topluluğunun ürettiği çekirdek sürümlerini, temaları ve eklentileri tek bir yerde listeleyen bir kaynak merkezidir. Yazılımcılar çalışmalarını paylaşır, kullanıcılar da bunları kolayca keşfeder.</p>'
            . '<h2>Kullanıcılar için</h2><ul><li>Eklentiler, temalar ve çekirdek ayrı sekmelerde listelenir; kategori, fiyat ve sıralama süzgeçleri vardır.</li><li>Her kaynağın sayfasında açıklama, döküman, sürüm geçmişi ve uyumluluk bilgisi bulunur.</li><li>Üyeler yorum, puan ve tepki verebilir.</li></ul>'
            . '<h2>Paylaşanlar için</h2><p>Bir kaynak paylaşmak için kapak görseli, ekran görüntüleri ve açıklama eklersiniz. Paket dosyasını yükleyebilir ya da harici bir indirme bağlantısı verebilirsiniz. Her yeni sürüm için sürüm notu yazılır; yönetim isterse paylaşımlar onaydan geçer.</p>'
            . '<h2>İndirme şartları</h2><p>İndirme; giriş yapmış olmaya, bir tepki ya da yorum bırakmaya veya satın almaya bağlanabilir. Ücretli kaynaklarda puanla, manuel ödeme (banka/IBAN) ile ya da harici bir satın alma bağlantısı üzerinden satış yapılabilir.</p>'
            . '<h2>Güvenlik</h2><p>İndirme dosyaları web kökünün dışındaki özel bir dizinde tutulur ve yalnızca şartlar sağlandığında sunulur. Yüklenen paketlerin türü, boyutu ve içeriği denetlenir.</p>',
    ],
    [
        'title' => 'MegaforBB için eklenti geliştirmeye giriş',
        'batch' => 1,
        'category' => 'rehberler',
        'featured' => false,
        'tags' => 'geliştirici, eklenti, rehber',
        'excerpt' => 'Bir MegaforBB eklentisi nelerden oluşur? Klasör yapısı, filtreler, rotalar, kurulum dosyası, dil dosyaları ve veritabanı için pratik bir başlangıç.',
        'body' => '<p>MegaforBB’de eklentiler, çekirdeğe dokunmadan yeni özellik eklemenizi sağlar. Bu yazıda bir eklentinin temel parçalarını ve dikkat edilecek noktaları özetliyoruz.</p>'
            . '<h2>Klasör yapısı</h2><p>Her eklenti <code>Inc/Plugin/EklentiAdi</code> klasöründe yaşar. Küçük bir eklenti şunlardan oluşabilir:</p><ul><li><code>plugin.json</code>: ad, sürüm, açıklama</li><li><code>plugin.php</code>: bağlanılacak olay, eylem ve filtreler</li><li><code>routes.php</code>: adresler ve denetleyiciler</li><li><code>install.php</code> / <code>uninstall.php</code>: kurulum ve kaldırma adımları</li><li><code>Controllers</code>, <code>Models</code>, <code>Services</code>, <code>views</code>, <code>lang</code></li></ul>'
            . '<h2>Filtrelerle entegrasyon</h2><p>Yönetim menüsüne öğe eklemek, site aramasına kaynak tanıtmak ya da üye profiline sekme eklemek için ilgili filtrelere bağlanırsınız. Çeviri satırlarını da bir filtreyle eklersiniz; Türkçe ve İngilizce dosyaları aynı anahtarlarla tutun.</p>'
            . '<h2>Görünümler</h2><p>Eklentinin Twig şablonları, eklenti adıyla bir ad alanı kazanır (ör. <code>@Blog/frontend/index</code>). Tema değişkenlerini kullanırsanız eklentiniz her temada uyumlu görünür.</p>'
            . '<h2>Veritabanı</h2><p>Tabloları, tekrar çalıştırılabilir (idempotent) bir migrasyon dosyasıyla oluşturun; eski migrasyonları değiştirmeyin, yeni bir dosya ekleyin. Migrasyonlar hata fırlatmamalı: mevcut kurulumları bozmak yerine sessizce atlamalı.</p>'
            . '<h2>Küçük ama önemli ayrıntılar</h2><ul><li>Eklenti modellerinde, Eloquent’in kendi metot adlarını (ör. <code>on</code>) ezmeyin.</li><li>Kullanıcıdan gelen HTML’i her zaman temizleyin; yorumları ve metinleri kaçışlayın.</li><li>CSS ve JS dosyalarını uzantısız, önbelleklenebilir bir adresten sunmak bazı sunucularda (nginx) sorunu önler.</li><li>Eklentinizi kapatılabilir ve kaldırıldığında veriyi silmeyecek biçimde tasarlayın.</li></ul>',
    ],
];
