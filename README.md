# MegaforBB Eklentileri

[MegaforBB](https://github.com/MegaforBB/MegaforBB) için ücretsiz eklentiler.

| Klasör | Ad | Açıklama |
|---|---|---|
| [`AiAutoReply`](AiAutoReply/) | AI Otomatik Yanit | Yeni acilan konular icin AI Asistan kullanicisiyla otomatik yanit uretir. |
| [`Blog`](Blog/) | Blog | Basit ve kapsamlı blog (/blog): kategoriler, etiketler, taslak/onay/zamanlı yayın, yorumlar, beğeni, RSS, SEO alanları ve ayrıntılı yönetim paneli. |
| [`Idelist`](Idelist/) | İdea Panosu | Üyelerin özellik isteği/fikir paylaşıp oy verdiği ve yönetimin durum takibi yaptığı pano (/idelist). Çekirdekten eklentiye taşındı; veriler tablolarda korunur. |
| [`Import`](Import/) | Veri Aktarımı | XenForo, MyBB ve MegaforBB forumlarından veri aktarır. Tek seferlik iş olduğu için çekirdekten çıkarıldı; ihtiyaç olunca etkinleştirin, işiniz bitince devre dışı bırakın. |
| [`Reset`](Reset/) | Sistem Sıfırlama | Forum içeriğini (konular, mesajlar, üyeler vb.) tamamen siler. Tehlikeli bir araç olduğu için çekirdekten çıkarıldı; yalnızca gerektiğinde etkinleştirin. |
| [`SeoPro`](SeoPro/) | SEO Pro | Kapsamlı forum SEO eklentisi: kategori/forum/konu bazlı başlık-meta-robots-canonical-şema, sitemap, robots.txt, yönlendirme, 404 izleme ve SEO denetimi. |
| [`Showcase`](Showcase/) | Vitrin | Çekirdek, tema ve eklenti vitrini (/vitrin): üyeler kaynak paylaşır, yorum/puan/tepki verir; indirme tepki, yorum veya satın alma şartına bağlanabilir. |

## Kurulum

1. Eklenti klasörünü (adını değiştirmeden) forumunuzun `Inc/Plugin/` dizinine kopyalayın.
2. Yönetim panelinde **Araçlar → Eklentiler** sayfasından etkinleştirin. Eksik tablolar etkinleştirme sırasında kurulur.

`Reset` forum içeriğini kalıcı olarak siler; yalnızca gerektiğinde etkinleştirin ve önce yedek alın.

`tools/` altındaki öz sınama betikleri çekirdek kurulumunun `tools/` dizinine kopyalanarak çalıştırılır.

## Lisans

Ücretsizdir ([MegaforBB License 1.0](LICENSE)). Koşullar kısaca:

- Sitenizin alt bilgisinde **MegaforBB** ve **Megabre** ibareleri bağlantılarıyla görünür kalmalıdır.
- Yazılımın kendisi satılamaz; kurulum, barındırma ve özelleştirme hizmeti satılabilir.
- Kopyalarda lisans ve telif bildirimi korunur.

## Katkı

Önce bir [issue](https://github.com/MegaforBB/plugins/issues) açın, ardından ona bağlı bir pull request gönderin.
