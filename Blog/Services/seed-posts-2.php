<?php

declare(strict_types=1);

/** Blog başlangıç yazıları, 2. grup (batch 2). Biçim için seed-posts.php'ye bakın. */
return [
    [
        'batch' => 2,
        'title' => 'Rol ve izin sistemi: kim neyi yapabilir?',
        'category' => 'rehberler',
        'featured' => false,
        'tags' => 'izinler, roller, yönetim',
        'excerpt' => 'Üye grupları ve izinler MegaforBB’de nasıl çalışır? Roller, grup bazlı izinler ve eklentilerin getirdiği yeni izinler için pratik bir rehber.',
        'body' => '<p>Bir topluluğu yönetirken en sık karşılaşılan soru şudur: “Bu kullanıcı bunu yapabilmeli mi?” MegaforBB’de bu sorunun cevabı rol ve izin sistemindedir.</p>'
            . '<h2>Roller ve gruplar</h2><p>Her üyenin bir rolü vardır (yönetici, moderatör, üye gibi). Kendi rollerinizi de oluşturabilir, bir rolü “personel” olarak işaretleyerek moderasyon araçlarına erişim verebilirsiniz.</p>'
            . '<h2>İzinler nasıl işler?</h2><p>İzinler gruplandırılmış tanımlardır: her tanımın bir açıklaması ve varsayılan değeri vardır. <em>Yönetim → Gruplar ve izinler</em> bölümünden bir rol için izni açıp kapatırsınız. Bir izin için rolde özel bir değer girilmemişse varsayılan değer geçerlidir.</p>'
            . '<h2>Eklentiler izin getirir</h2><p>Eklentiler kendi izinlerini tanımlar. Örneğin Blog eklentisi şu izinleri ekler:</p><ul><li><code>blog.write</code>: yazı yazabilir (taslak veya onaya gönderme)</li><li><code>blog.publish</code>: yazısını onay beklemeden yayınlayabilir</li><li><code>blog.comment</code>: yorum yapabilir ve beğenebilir</li><li><code>blog.moderate</code>: onay kuyruğunu ve yorumları yönetebilir</li><li><code>blog.manage</code>: ayarları, kategorileri ve etiketleri yönetebilir</li></ul>'
            . '<h2>İyi uygulamalar</h2><ul><li>Yeni bir izni önce küçük bir role verip deneyin, sonra genişletin.</li><li>Yönetici rolünü az sayıda güvenilir kişiyle sınırlayın.</li><li>Moderatörlere yalnızca ihtiyaç duydukları izinleri verin; “en az yetki” ilkesi topluluğunuzu korur.</li><li>İzin değişikliklerini bir deneme hesabıyla doğrulayın.</li></ul>',
    ],
    [
        'batch' => 2,
        'title' => 'Moderasyon araçları: uyarı, yasak ve rapor yönetimi',
        'category' => 'rehberler',
        'featured' => false,
        'tags' => 'moderasyon, topluluk, güvenlik',
        'excerpt' => 'Sağlıklı bir topluluk için moderatörlerin elindeki araçlar: raporlar, uyarılar, yasaklar, moderatör notları ve onay kuyrukları.',
        'body' => '<p>İyi bir topluluk kendiliğinden oluşmaz; iyi kurallar, hızlı müdahale ve adil moderasyon gerekir. MegaforBB moderatörlere bunun için ayrı bir kontrol alanı ve araçlar sunar.</p>'
            . '<h2>Raporlar</h2><p>Üyeler uygunsuz bulduğu iletileri raporlayabilir. Moderatörler bekleyen raporları tek yerden görür, ilgili iletiye gidip karar verir ve raporu kapatır.</p>'
            . '<h2>Uyarılar ve yasaklar</h2><ul><li><strong>Uyarı:</strong> kural ihlalinde üyeye gerekçeli uyarı verilir; süreli olabilir ve geri alınabilir.</li><li><strong>Yasak:</strong> süreli ya da süresiz yasak uygulanabilir, kaldırılabilir.</li><li><strong>Moderatör notları:</strong> bir üye hakkında yalnızca personelin görebileceği notlar tutulur; ekip içi bilgi aktarımı kolaylaşır.</li></ul>'
            . '<h2>Onay kuyrukları</h2><p>Onay gerektiren içerikler (ör. onaylı gönderilen konular, Vitrin kaynakları, blog yazıları ve yorumlar) moderatörün onayını bekler. Her modülün kendi kuyruğu vardır; bekleyen sayıları kontrol panelinden izleyebilirsiniz.</p>'
            . '<h2>Öneriler</h2><ol><li>Kurallarınızı açık ve kısa yazın, görünür bir yere koyun.</li><li>Önce uyarı, sonra yasak gibi kademeli bir yaptırım düzeni belirleyin.</li><li>Kararlarınızın gerekçesini kaydedin; notlar sonraki moderatöre yol gösterir.</li><li>Tekrarlayan sorunlarda otomatik filtreleri (yasaklı kelimeler, spam korumaları) devreye alın.</li></ol>',
    ],
    [
        'batch' => 2,
        'title' => 'Forumunuzu güvende tutun: iki adımlı doğrulama, spam koruması ve yedekleme',
        'category' => 'rehberler',
        'featured' => false,
        'tags' => 'güvenlik, yedekleme, spam',
        'excerpt' => 'Canlıya almadan önce ve düzenli olarak gözden geçirmeniz gereken güvenlik adımları: hesap güvenliği, spam engelleme, yedekler ve güncel kalma.',
        'body' => '<p>Bir forumun güvenliği tek bir ayara bağlı değildir; küçük ama düzenli alışkanlıkların toplamıdır. İşte pratik bir kontrol listesi.</p>'
            . '<h2>Hesap güvenliği</h2><ul><li>Yönetici ve moderatör hesaplarında <strong>iki adımlı doğrulamayı</strong> (2FA) açın.</li><li>Güçlü ve benzersiz parolalar kullanın; ortak hesap kullanmayın.</li><li>Yönetim panelinin adresini (<code>ADMIN_PATH</code>) varsayılandan farklı bir değere ayarlamayı düşünün.</li></ul>'
            . '<h2>Spam ve kötüye kullanım</h2><ul><li>Yeni üye kayıtları için e-posta alan adı ve kullanıcı adı engelleme listelerini kullanın.</li><li>Spam koruma servislerini ve yasaklı kelime filtrelerini etkinleştirin.</li><li>Yeni üyelerin ilk iletilerini onaya almayı değerlendirin.</li></ul>'
            . '<h2>Yedekleme</h2><p>Yönetim panelindeki yedekleme aracıyla veritabanı ve dosya yedeği alabilirsiniz. Ayrıca sistem güncellemesi sırasında otomatik yedek alınır ve son beş yedek saklanır. Yedeklerinizi sunucunuzun dışında bir yerde de saklayın ve zaman zaman geri yüklemeyi deneyin.</p>'
            . '<h2>Güncel kalın</h2><p>Yeni sürümler güvenlik düzeltmeleri de içerir. Güncellemeleri yönetim panelinden tek tıkla uygulayabilirsiniz; sürüm notlarını okumayı unutmayın.</p>'
            . '<h2>Ortam ayarları</h2><ul><li>Canlı sitede <code>APP_ENV=Production</code> kullanın.</li><li>Siteyi HTTPS ile yayınlayın.</li><li><code>.env</code> dosyasını ve <code>Content/</code> dizinini web erişimine kapalı tutun.</li></ul>',
    ],
    [
        'batch' => 2,
        'title' => 'Tema seçimi ve özelleştirme: forumunuza kendi yüzünü verin',
        'category' => 'rehberler',
        'featured' => false,
        'tags' => 'tema, tasarım, özelleştirme',
        'excerpt' => 'MegaforBB temalarının mantığı, tema değiştirme ve kendi temanızı geliştirirken dikkat etmeniz gereken noktalar.',
        'body' => '<p>Bir forumun ilk izlenimi temasıdır. MegaforBB’de tema, sayfaların görünümünü belirleyen Twig şablonlarından, stil ve betik dosyalarından oluşur; çekirdek koda dokunmadan değiştirilebilir.</p>'
            . '<h2>Tema değiştirme</h2><p><em>Yönetim → Görünüm → Temalar</em> bölümünden aktif temayı seçersiniz. Tema yönetim panelinin görünümünden bağımsızdır; panelin kendi teması vardır.</p>'
            . '<h2>Tema nasıl çalışır?</h2><ul><li>Şablonlar Twig ile yazılır; temanız bir şablonu tanımlamazsa varsayılan temadaki karşılığı kullanılır.</li><li>Renkler ve yüzeyler CSS değişkenleriyle tanımlanır; bu sayede eklentiler her temada uyumlu görünebilir.</li><li>Sayfalar arası geçişlerde tema yalnızca içeriği değiştirir; üst menü ve alt bölüm sabit kalır.</li></ul>'
            . '<h2>Kendi temanızı geliştirirken</h2><ol><li>Varsayılan temayı kopyalayıp küçük adımlarla değiştirin.</li><li>Renkleri ve boşlukları sabit değerler yerine değişkenlerle tanımlayın.</li><li>Eklenti sayfalarını da deneyin: Vitrin, Blog ve İdea Panosu gibi sayfalar temanızın değişkenlerini kullanır.</li><li>Mobil görünümü ve klavye ile gezinmeyi mutlaka test edin.</li></ol>'
            . '<h2>İpucu</h2><p>Bir tasarım iyileştirmesi yaparken, sitenizde aktif olan tema ile birlikte diğer temalarda da sonucu kontrol edin; böylece her kullanıcı aynı kaliteyi görür. Ayrıntılı bilgi için dökümantasyondaki <em>Tema geliştirme kılavuzu</em>na bakın.</p>',
    ],
    [
        'batch' => 2,
        'title' => 'İtibar, ödül ve bildirimlerle üye katılımını artırın',
        'category' => 'genel',
        'featured' => false,
        'tags' => 'topluluk, itibar, katılım',
        'excerpt' => 'Bir topluluğun canlı kalması için üyeleri motive eden araçlar: itibar puanları, ödül seviyeleri, bildirimler ve davetiyeler.',
        'body' => '<p>Forum kurmak kolaydır; canlı tutmak emek ister. MegaforBB’nin katılımı destekleyen birkaç aracı, doğru kullanıldığında topluluğunuzun ritmini belirler.</p>'
            . '<h2>İtibar sistemi</h2><p>Üyeler birbirlerinin iletilerini değerlendirerek itibar kazandırabilir. İtibar, yardımsever üyeleri görünür kılar ve kaliteli içerik üretmeyi teşvik eder. Ayarları <em>Yönetim</em> panelinden yapabilirsiniz.</p>'
            . '<h2>Ödül seviyeleri</h2><p>Üyelerin etkinliğine göre ulaştığı seviyeler tanımlayabilirsiniz. Seviyeler profilde görünür; üyelere hedef verir ve katkıyı tanır.</p>'
            . '<h2>Bildirimler</h2><p>Yanıtlar, mesajlar, takip edilen konular ve eklentilerin olayları üyelere bildirim olarak ulaşır. Bildirimler sayesinde üyeler siteye geri döner; çok sık bildirim ise yorucu olur, bu yüzden ayarları dengeli tutun.</p>'
            . '<h2>Davetiyeler</h2><p>Davetiye sistemiyle yeni üyelerin kayıt olmasını kontrol edebilir ya da mevcut üyelerin arkadaşlarını getirmesini teşvik edebilirsiniz.</p>'
            . '<h2>Küçük ipuçları</h2><ul><li>Yeni üyeleri karşılayan kısa bir “Merhaba” konusu açın.</li><li>Düzenli içerik ritmi oluşturun; bu blogu duyurular ve rehberler için kullanabilirsiniz.</li><li>Katkı yapanları herkesin önünde teşekkürle anın.</li><li>Fikir panosu ile üyelerin sitenin geleceğine katkı vermesini sağlayın.</li></ul>',
    ],
];
