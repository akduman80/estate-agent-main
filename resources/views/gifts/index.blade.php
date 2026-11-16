<x-layouts.modern title="Hediye Mağazası · Kişiye Özel Baskı | ZYD EMLAK" description="Osmaniye'de kişiye özel kupa, hediyelik ve kendi tekstil ürünlerinize baskı hizmeti. Kupa baskı dahil 250 TL, A4 tekstil baskısı 200 TL. WhatsApp ile bilgi alın.">
    @push('head')
        <link rel="stylesheet" href="{{ asset('css/gifts.css') }}?v={{ filemtime(public_path('css/gifts.css')) }}">
    @endpush
    @php
        $products = [
            ['Kupa Bardak', 'Baskı dahil 250 TL / adet', 'Aile fotoğrafı baskılı beyaz kupa bardak', false],
            ['Nescafe Bardağı', 'Fiyat bilgisi için iletişime geçin', 'Çiçek desenli kişiye özel Nescafe bardağı', false],
            ['Türk Kahvesi Bardağı', 'Fiyat bilgisi için iletişime geçin', 'Mavi desen baskılı Türk kahvesi fincanı ve tabağı', false],
            ['Tişört', 'Baskı Hizmeti', 'Aile fotoğrafı baskılı beyaz tişört örneği', true],
            ['Sweatshirt', 'Baskı Hizmeti', 'Kurt portresi baskılı gri sweatshirt örneği', true],
            ['Gömlek / Polo', 'Baskı Hizmeti', 'Göğüs kısmı desen baskılı beyaz polo örneği', true],
            ['Mont', 'Baskı Hizmeti', 'Göğüs kısmı desen baskılı lacivert mont örneği', true],
            ['Havlu', 'Baskı Hizmeti', 'Lavanta desen baskılı beyaz havlu örnekleri', true],
            ['Çorap', 'Baskı Hizmeti', 'Arda isimli, 10 numaralı beyaz spor çorap örneği', true],
            ['Magnet', 'Buzdolabı Süsü · Fiyat için iletişime geçin', 'Aile fotoğraflarından hazırlanmış buzdolabı magnetleri', false],
        ];
        $whatsapp = 'https://wa.me/905303607769';
    @endphp
    <main class="gift-store">
        <div class="gift-store__container">
            <nav class="gift-store__breadcrumb" aria-label="İçerik yolu"><a href="{{ route('home') }}">Anasayfa</a><span aria-hidden="true">›</span><span aria-current="page">Hediye Mağazası</span></nav>
            <section class="gift-store__hero" aria-labelledby="gift-title">
                <div class="gift-store__hero-photo" role="img" aria-label="Aile fotoğrafı baskılı tişört, kupa bardak ve lavanta desenli havlu örnekleri"></div>
                <div class="gift-store__intro">
                    <h1 id="gift-title">Kişiye Özel Baskı ve Hediyelik Eşya Mağazası</h1>
                    <p>Kişisel fotoğraf, isim, logo ve özel tasarımlarınızla size özel baskı ürünleri hazırlıyoruz.</p>
                </div>
                <div class="gift-store__services">
                    <ul>
                        <li>Kupa, Nescafe ve Türk kahvesi bardaklarına baskı.</li>
                        <li><strong>Tekstil ürünlerinizi siz getirin, baskısını biz yapalım!</strong></li>
                        <li>Tişört, sweatshirt, gömlek, mont, havlu, çorap ve diğer baskıya uygun tekstil ürünlerine özel baskı hizmeti.</li>
                        <li>Tekli ve toplu sipariş imkânı.</li>
                    </ul>
                    <div class="gift-store__price"><svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M6 9V2h9l3 3v4M15 2v4h3M6 18H3V9h18v9h-3M6 14h12v8H6zM17 11h2" /></svg><span>A4 Baskı Alanı <b>200 TL</b></span></div>
                </div>
            </section>

            <section aria-label="Ürünler ve baskı hizmetleri" class="gift-store__catalog">
                @foreach($products as $product)
                    <a class="gift-store__product" href="{{ $whatsapp }}?text={{ rawurlencode('Merhaba, '.$product[0].' '.($product[3] ? 'baskı hizmeti' : 'ürünü').' hakkında bilgi almak istiyorum.') }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $product[0] }} hakkında WhatsApp ile bilgi alın">
                        <div class="gift-store__product-photo gift-store__product-photo--{{ $loop->index }}" role="img" aria-label="{{ $product[2] }}"></div>
                        <div class="gift-store__product-label"><h2>{{ $product[0] }}</h2><p>{{ $product[1] }}</p></div>
                    </a>
                @endforeach
            </section>
            <p class="gift-store__sample-note">Görseller kişiye özel baskı örnekleridir. Bardaklar işletmemiz tarafından sağlanır ve baskılı olarak satılır. Tekstil ürünlerinizi siz getirirsiniz, uygun ürünlerinize baskı hizmeti verilir.</p>

            <section class="gift-store__details" aria-label="Fiyat ve teslimat bilgileri">
                <article class="gift-store__panel">
                    <h2>Baskı ve fiyat bilgileri</h2>
                    <dl class="gift-store__prices"><div><dt>Baskı dahil standart kupa bardak</dt><dd>250 TL / adet</dd></div><div><dt>A4 tekstil baskı alanı</dt><dd>200 TL</dd></div><div><dt>Toplu siparişler</dt><dd>Adede göre özel fiyatlandırma</dd></div></dl>
                    <p>Bir A4 baskı alanına kaç farklı küçük tasarım sığarsa sığsın, tek baskı alanının fiyatı 200 TL'dir. Birden fazla A4 baskı alanı gerektiğinde fiyat alan sayısına göre hesaplanır.</p>
                    <p>Nescafe bardağı, Türk kahvesi fincanı ve magnet için fiyat bilgisi almak üzere bizimle iletişime geçin.</p>
                </article>
                <article class="gift-store__panel">
                    <h2>Osmaniye Geneline Kişiye Özel Baskı Hizmeti</h2>
                    <ul><li>Ürünler iş yerimizden elden teslim alınır.</li><li>Kargo gönderimi yapılmaz.</li><li>Toplu siparişlerde Osmaniye içerisinde anlaşmaya bağlı adrese teslimat değerlendirilebilir.</li><li>Teslim tarihi sipariş sırasında belirlenir.</li></ul>
                </article>
            </section>

            <section class="gift-store__order gift-store__panel" aria-labelledby="gift-order-title">
                <h2 id="gift-order-title">Sipariş süreci</h2>
                <p class="gift-store__payment-note">Siparişlerimizde üretim, ödemenin tamamı alındıktan ve tasarım müşteri tarafından onaylandıktan sonra başlar.</p>
                <ol><li>Ürünleri inceleyin.</li><li>WhatsApp üzerinden bizimle iletişime geçin.</li><li>Fotoğrafınızı, logonuzu veya baskı tasarımınızı gönderin.</li><li>Ürün adedi, toplam fiyat ve teslim tarihini birlikte belirleyelim.</li><li>Ücretin tamamını havale veya FAST ile ödeyin. Hesap bilgileri görüşme sonrasında özel olarak paylaşılır.</li><li>Ödemeniz doğrulanır ve tasarımı onaylarsınız.</li><li>Üretiminiz başlar.</li><li>Ürün hazır olduğunda sizi bilgilendiririz.</li></ol>
                <p>Bu sayfa ürün tanıtımı ve iletişim amaçlıdır. Sipariş ayrıntıları WhatsApp görüşmesinde belirlenir.</p>
            </section>

            <section class="gift-store__benefits" aria-label="Baskı hizmetimizin avantajları">
                @foreach([['fa-wand-magic-sparkles', 'Kişiye Özel Tasarım'], ['fa-print', 'Hızlı ve Kaliteli Baskı'], ['fa-boxes-stacked', 'Toplu Sipariş Avantajı'], ['fa-building', 'Kurumsal ve Özel Siparişler']] as [$icon, $label])
                    <div><i class="fa-solid {{ $icon }}" aria-hidden="true"></i><h2>{{ $label }}</h2></div>
                @endforeach
            </section>
            <section class="gift-store__contact" aria-label="Sipariş ve iletişim">
                <a href="tel:+905303607769"><i class="fa-solid fa-phone" aria-hidden="true"></i><span><strong>Sipariş ve Bilgi İçin Bize Ulaşın</strong><small>0530 360 77 69</small></span></a>
                <a class="gift-store__whatsapp" href="{{ $whatsapp }}?text={{ rawurlencode('Merhaba, kişiye özel baskı ve hediyelik ürünler hakkında bilgi almak istiyorum.') }}" target="_blank" rel="noopener noreferrer"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i><span><strong>WhatsApp ile Hemen Yazın</strong><small>Ürün ve adet bilgisini paylaşın</small></span></a>
                <a href="{{ $whatsapp }}?text={{ rawurlencode('Merhaba, baskı için fotoğrafımı veya tasarım dosyamı göndermek istiyorum.') }}" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-image" aria-hidden="true"></i><span><strong>Tasarımınızı Gönderin</strong><small>WhatsApp üzerinden fotoğraf ve dosya paylaşın</small></span></a>
            </section>
        </div>
    </main>
</x-layouts.modern>
