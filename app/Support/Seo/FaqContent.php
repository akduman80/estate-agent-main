<?php

namespace App\Support\Seo;

/**
 * Sık Sorulan Sorular (/sss) içeriği.
 * Resmî bilgiler kaynaklarıyla birlikte verilir; fiyat, oran veya firma hakkında doğrulanmamış iddia içermez.
 * Her blok ['p' => metin] ya da ['ul' => [madde, ...]] biçimindedir.
 */
class FaqContent
{
    /**
     * @return array<int, array{id: string, question: string, blocks: array<int, array<string, mixed>>, links?: array<int, array<string, string>>, sources: array<int, array{label: string, url: string}>}>
     */
    public static function items(string $phone, string $email): array
    {
        // Sayılar sitenin kendi ayarlarından okunur; kural değişirse SSS de kendiliğinden güncellenir.
        $days = (int) config('listings.publication_days');
        $grace = (int) config('listings.renewal_grace_days');
        $photos = (int) config('listings.photos.max_files');
        $videoSeconds = (int) config('listings.video.max_duration_seconds');
        $quota = app(\App\Services\ListingQuotaService::class);
        $individualLimit = (int) $quota->defaultLimit(new \App\Models\User(['role' => \App\Enums\UserRole::INDIVIDUAL]));
        $businessLimit = (int) $quota->defaultLimit(new \App\Models\User(['role' => \App\Enums\UserRole::AGENT]));

        $address = 'Kazım Karabekir Mah., Beycioğlu Ali Ağa Cad. No: 100/A, Merkez / Osmaniye';

        return [
            [
                'id' => 'osmaniye-satilik-ev-nasil-bulunur',
                'question' => "Osmaniye'de satılık ev nasıl bulunur?",
                'blocks' => [
                    ['p' => "www.zydemlak.com'daki \"Tüm İlanlar\" sayfasında il, ilçe, mahalle, fiyat ve metrekareye göre filtreleme yapabilirsiniz. İlçeye ve türe göre hazırlanmış sayfalar da var, örneğin \"Osmaniye Satılık Daire\" veya \"Osmaniye Kadirli Satılık\". Aradığınızı bulamazsanız {$phone} numarasından bizi arayıp ne aradığınızı söyleyebilirsiniz."],
                ],
                'sources' => [],
            ],
            [
                'id' => 'haritada-ilan-arama',
                'question' => 'İlanları haritada görebilir miyim?',
                'blocks' => [
                    ['p' => "Evet. \"Haritada İlan Ara\" sayfasında konumunu paylaşan yayındaki ilanlar harita üzerinde gösterilir. İl, ilan türü, kategori, fiyat ve metrekareye göre filtreleme yapabilirsiniz. Konumu gizlenen ilanları \"Tüm İlanlar\" listesinde arayabilirsiniz."],
                ],
                'links' => [['label' => 'Haritada İlan Ara', 'route' => 'tools.map'], ['label' => 'Tüm İlanlar', 'route' => 'listings.index']],
                'sources' => [],
            ],
            [
                'id' => 'siteye-nasil-uye-olunur',
                'question' => "zydemlak.com'a nasıl üye olunur?",
                'blocks' => [
                    ['p' => 'Üye Ol sayfasında iki üyelik türünden birini seçersiniz: bireysel üyelik veya emlak işletmesi üyeliği.'],
                    ['ul' => [
                        'Bireysel üyelikte ad, soyad, T.C. kimlik numarası, telefon, e-posta, il, ilçe, mahalle ve şifre istenir. Şifre en az 10 karakter olmalı, büyük harf, küçük harf ve rakam içermelidir.',
                        'Emlak işletmesi üyeliğinde bunlara ek olarak ofis adı, Taşınmaz Ticareti Yetki Belgesi numarası, vergi dairesi, vergi numarası ve adres istenir. İşletme hesapları yönetici onayından sonra kullanıma açılır.',
                        'Zorunlu sözleşmeleri onaylamanız gerekir. Güvenliğiniz için e-posta adresinize veya telefonunuza doğrulama kodu gönderilebilir.',
                    ]],
                ],
                'links' => [['label' => 'Üye Ol', 'route' => 'register']],
                'sources' => [],
            ],
            [
                'id' => 'kac-ilan-yayinlayabilirim',
                'question' => 'Kaç ilan yayınlayabilirim?',
                'blocks' => [
                    ['p' => "Yönetici hesabınız için farklı bir sınır belirlemediyse bireysel üyeler aynı anda en fazla {$individualLimit}, emlak işletmeleri en fazla {$businessLimit} aktif ilan yayınlayabilir. Güncel ilan hakkınız hesap panelindeki ilan istatistiklerinde gösterilir. Aktif ilan sayınız sınıra ulaştığında yeni ilan ekleyemezsiniz; yayından kaldırılan veya silinen ilanlar sınıra sayılmaz."],
                ],
                'links' => [],
                'sources' => [],
            ],
            [
                'id' => 'nasil-ilan-verilir',
                'question' => 'Sitede nasıl ilan verilir?',
                'blocks' => [
                    ['ul' => [
                        'Üye girişi yaptıktan sonra hesap panelinizde İlanlar bölümünden yeni ilan oluşturun.',
                        "İlan bilgilerini girin; en fazla {$photos} fotoğraf ve en fazla {$videoSeconds} saniyelik bir video ekleyebilirsiniz.",
                        'Tapulu taşınmazlar için EİDS kimlik ve ilan doğrulamasını tamamlayın. Emlak işletmesi olarak ilan veriyorsanız mal sahibinin e-Devlet üzerinden size yetki vermiş olması gerekir.',
                        'İlanınızı gönderdiğinizde yönetici onayına düşer. Onaylandıktan sonra yayına girer.',
                    ]],
                ],
                'links' => [],
                'sources' => [],
            ],
            [
                'id' => 'ilan-suresi-dolunca-ne-olur',
                'question' => 'İlanım ne kadar süre yayında kalır, süresi dolunca ne olur?',
                'blocks' => [
                    ['p' => "İlanlar onaylandıktan sonra {$days} gün yayında kalır. Süre dolmadan 3 gün önce size e-posta gönderilir."],
                    ['p' => "Süresi dolan ilan yayından kaldırılır. {$grace} gün içinde yenilemezseniz ilan fotoğraflarıyla birlikte kalıcı olarak silinir; silinmeden 2 gün önce size tekrar e-posta gönderilir. İlanı hesap panelinizden veya e-postadaki \"İlanı Yenile\" bağlantısından yenileyebilirsiniz. Yenilenen ilan {$days} gün daha yayında kalır."],
                    ['p' => 'Yenileme için ilanın EİDS yetkisinin hâlâ geçerli olması ve aktif ilan hakkınızın dolu olmaması gerekir.'],
                ],
                'links' => [],
                'sources' => [],
            ],
            [
                'id' => 'ilandaki-eids-onayi-ne-demek',
                'question' => 'İlanlardaki EİDS onayı yazısı ne anlama gelir?',
                'blocks' => [
                    ['p' => "Bireysel ilanlarda \"Bu Gayrimenkul İçin Eids Onayı Alınmıştır\" yazısı, ilanın Ticaret Bakanlığı'nın EİDS sistemi üzerinden doğrulandığını gösterir. Emlak işletmesi ilanlarında ise işletmenin adı ve yetki belgesi numarası ile birlikte, işletmenin bu gayrimenkul için EİDS sisteminde ilan verme iznine sahip olduğu yazar."],
                    ['p' => 'Bu yazı yalnızca ilanın doğrulaması geçerli olduğu sürece gösterilir. Yazı, tapu işlemi için yetki veya taşınmazın durumuna dair bir garanti anlamına gelmez; satın almadan önce tapu kaydını mutlaka kontrol edin.'],
                ],
                'links' => [['label' => 'EİDS nedir?', 'anchor' => 'eids-nedir']],
                'sources' => [],
            ],
            [
                'id' => 'ev-alirken-nelere-dikkat-edilmeli',
                'question' => 'Ev alırken nelere dikkat edilmelidir?',
                'blocks' => [
                    ['ul' => [
                        'Satıcının tapudaki malik olup olmadığını kontrol edin. Tapu kaydında ipotek, haciz veya şerh gibi kısıtlamalar olup olmadığına bakın.',
                        'Binanın kat mülkiyetli mi, kat irtifaklı mı olduğuna ve yapı kullanma izni (iskân) alınıp alınmadığına bakın.',
                        'Aidatı, ortak giderleri ve varsa birikmiş borçları öğrenin.',
                        'Binanın yapım yılını ve deprem güvenliğini değerlendirin. Zorunlu deprem sigortası (DASK) olup olmadığını sorun.',
                        "Tapu devrini her zaman Tapu Müdürlüğü'nde, resmî işlemle yapın.",
                    ]],
                ],
                'sources' => [],
            ],
            [
                'id' => 'arsa-almadan-once-belgeler',
                'question' => 'Arsa satın almadan önce hangi belgeler incelenmelidir?',
                'blocks' => [
                    ['ul' => [
                        'Tapu kaydını ve takyidat (kısıtlama) bilgilerini inceleyin.',
                        'Belediyeden imar durumu belgesini alın. Yapılaşma izni, emsal, kat sayısı ve çekme mesafeleri bu belgede yazar.',
                        'Ada ve parsel bilgisini, parselin haritadaki konumunu ve sınırlarını kontrol edin.',
                        'Tapu hisseliyse diğer hissedarları ve paylaşım durumunu öğrenin.',
                        'Arsanın yola cephesine ve altyapısına (yol, su, elektrik) bakın.',
                    ]],
                ],
                'sources' => [],
            ],
            [
                'id' => 'ada-parsel-sorgulama',
                'question' => 'Ada ve parsel sorgulaması nasıl yapılır?',
                'blocks' => [
                    ['p' => "Tapu ve Kadastro Genel Müdürlüğü'nün parselsorgu.tkgm.gov.tr adresindeki Parsel Sorgu uygulamasına il, ilçe, mahalle, ada ve parsel numarasını girin. Böylece parselin konumunu ve alanını görebilirsiniz. Tapu kaydınızın ayrıntıları için e-Devlet'teki \"Tapu Bilgileri Sorgulama\" hizmetini kullanabilirsiniz."],
                    ['p' => "Sitemizdeki \"Arsa ve Parsel Sorgula\" aracında il, ilçe, mahalle, ada ve parsel bilgilerinizi hazırlayıp resmî TKGM sorgulamasını yeni sekmede açabilirsiniz. Araç TKGM'den veri çekmez ve sorgu bilgilerinizi saklamaz. Parsel bilgisi kesin imar veya mülkiyet onayı değildir."],
                ],
                'links' => [['label' => 'Arsa ve Parsel Sorgula', 'route' => 'tools.parcel']],
                'sources' => [
                    ['label' => 'TKGM Parsel Sorgu', 'url' => 'https://parselsorgu.tkgm.gov.tr/'],
                ],
            ],
            [
                'id' => 'kat-irtifaki-kat-mulkiyeti-farki',
                'question' => 'Kat irtifakı ile kat mülkiyeti arasındaki fark nedir?',
                'blocks' => [
                    ['p' => "Kat irtifakı, henüz yapılacak ya da yapımı süren bir binada, bağımsız bölümler için arsa payına bağlı olarak kurulan haktır. Kat mülkiyeti ise binanın tamamlanıp yapı kullanma izni (iskân) almasından sonra bağımsız bölüm üzerinde kurulan mülkiyettir. 634 sayılı Kat Mülkiyeti Kanunu'na göre yapı kullanma izni alındığında kat irtifakı kat mülkiyetine çevrilir."],
                ],
                'sources' => [
                    ['label' => 'Tapu ve Kadastro Genel Müdürlüğü, resen kat mülkiyetine geçiş', 'url' => 'https://tkgm.gov.tr/sites/default/files/2021-01/resen_kat_mulkiyeti.pdf'],
                ],
            ],
            [
                'id' => 'emlak-yetkilendirmesi-nasil-yapilir',
                'question' => 'Emlak yetkilendirmesi nasıl yapılır?',
                'blocks' => [
                    ['p' => "Önce mal sahibi ile emlak işletmesi yazılı bir yetkilendirme sözleşmesi yapar. Ardından mal sahibi e-Devlet'te \"EİDS Taşınmaz İlanı Yetkilendirme İşlemleri\" hizmetine girer, taşınmazını seçer, emlak işletmesinin yetki belgesi numarasını yazar ve yetki bitiş tarihini seçer. Ticaret Bakanlığı'na göre yetki süresi en az 3 ay olmalıdır. Bu yetki yalnızca ilan vermek içindir, tapu işlemleri için geçerli değildir."],
                ],
                'sources' => [
                    ['label' => 'Ticaret Bakanlığı, EİDS yetki doğrulama duyurusu', 'url' => 'https://ticaret.gov.tr/kurumsal-haberler/elektronik-ilan-dogrulama-sistemi-eids-yetki-dogrulama-uygulamasi-hayata-gecirildi'],
                ],
            ],
            [
                'id' => 'eids-nedir',
                'question' => 'EİDS nedir?',
                'blocks' => [
                    ['p' => "EİDS (Elektronik İlan Doğrulama Sistemi), Ticaret Bakanlığı'nın emlak ilanlarında kimlik ve yetki doğrulaması yaptığı sistemdir. Amacı sahte ilanları ve yetkisiz emlakçılığı önlemektir. Kimlik doğrulaması 1 Kasım 2023'te başladı. Yetki doğrulaması 15 Eylül 2024'te başladı ve 1 Ocak 2025'ten itibaren tamamen zorunlu oldu. Tapu sahibi, eşi ve birinci ya da ikinci derece kan hısımları bireysel ilan verebilir. Emlak işletmeleri ise mal sahibinin e-Devlet'ten verdiği yetkiyle ilan yayımlar."],
                ],
                'sources' => [
                    ['label' => 'Ticaret Bakanlığı, EİDS yetki doğrulama duyurusu', 'url' => 'https://ticaret.gov.tr/kurumsal-haberler/elektronik-ilan-dogrulama-sistemi-eids-yetki-dogrulama-uygulamasi-hayata-gecirildi'],
                ],
            ],
            [
                'id' => 'kira-artis-orani-nasil-hesaplanir',
                'question' => 'Kira artış oranı nasıl hesaplanır?',
                'blocks' => [
                    ['p' => "Konut ve çatılı iş yeri kiralarında yenilenen kira yılındaki artış, bir önceki kira yılındaki tüketici fiyat endeksinin (TÜFE) on iki aylık ortalamalara göre değişim oranını geçemez (Türk Borçlar Kanunu madde 344). Konut kiralarındaki %25'lik geçici sınır 1 Temmuz 2024'te sona erdi."],
                    ['p' => "Hesap şöyle yapılır: yeni kira en fazla eski kira × (1 + TÜFE on iki aylık ortalama değişim oranı) olabilir. Bu oranı TÜİK her ay açıklar. Kira döneminizin başladığı aydan önce açıklanan oranı kullanın. Beş yılı dolduran kira ilişkilerinde taraflar anlaşamazsa kira bedelini, emsal kiraları da dikkate alarak hâkim belirler."],
                    ['p' => "Sitemizdeki \"Kira Artışı Hesapla\" aracı, mevcut kira ve yenileme tarihine göre TÜİK'in on iki aylık ortalama oranıyla üst sınırı hesaplar. Sonuç bilgilendirme amaçlıdır, kesin mahkeme sonucu değildir."],
                ],
                'links' => [['label' => 'Kira Artışı Hesapla', 'route' => 'tools.rent']],
                'sources' => [
                    ['label' => 'Türk Borçlar Kanunu madde 344', 'url' => 'https://av-saimincekas.com/turk-borclar-kanunu-madde-344/'],
                    ['label' => '%25 sınırının sona ermesi', 'url' => 'https://medyascope.tv/2024/07/01/yuzde-25-siniri-sona-erdi-kira-artislari-tufeye-gore-belirlenecek/'],
                ],
            ],
            [
                'id' => 'emlak-komisyonu-ne-kadar',
                'question' => 'Emlak komisyonu ne kadar?',
                'blocks' => [
                    ['p' => "ZİYADE EMLAK'ta satışta hizmet bedeli, alıcıdan ve satıcıdan ayrı ayrı satış bedelinin %2'si + KDV'dir. Kiralamada hizmet bedeli bir aylık kira bedeli + KDV'dir."],
                ],
                'sources' => [],
            ],
            [
                'id' => 'gayrimenkul-yatirimi-dikkat',
                'question' => 'Gayrimenkul yatırımında nelere dikkat edilmelidir?',
                'blocks' => [
                    ['ul' => [
                        'Bölgenin imar durumunu ve planlanan yatırımları (yol, okul, sanayi) belediyeden öğrenin.',
                        'Satın alma maliyetine tapu harcını, vergileri ve diğer giderleri ekleyerek hesap yapın.',
                        'Kira getirisi bekliyorsanız bölgedeki benzer ilanların kira bedellerini karşılaştırın.',
                        'Tapu kaydını, imar durumunu ve yapı kullanma iznini mutlaka kontrol edin.',
                    ]],
                    ['p' => 'Bu bilgiler genel bilgilendirme amaçlıdır, yatırım tavsiyesi değildir.'],
                ],
                'sources' => [],
            ],
            [
                'id' => 'ziyade-emlak-iletisim',
                'question' => 'ZİYADE EMLAK ile nasıl iletişim kurabilirim?',
                'blocks' => [
                    ['p' => "{$phone} numarasından arayabilir, {$email} adresine e-posta gönderebilir ya da {$address} adresindeki ofisimize gelebilirsiniz. İletişim bilgileri her ilan sayfasında da yer alır."],
                ],
                'sources' => [],
            ],
        ];
    }

    /** Bir cevabın düz metni (FAQPage şeması için). */
    public static function plainAnswer(array $item): string
    {
        $parts = [];
        foreach ($item['blocks'] as $block) {
            if (isset($block['p'])) {
                $parts[] = $block['p'];
            }
            if (isset($block['ul'])) {
                $parts[] = implode(' ', $block['ul']);
            }
        }

        return implode(' ', $parts);
    }
}
