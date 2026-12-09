import { Link } from "react-router-dom"

export function Landing() {
  return <article className="atelier-home">
    <section className="atelier-hero">
      <picture>
        <source media="(max-width: 700px)" srcSet="/media/atelier-mobile.webp" />
        <img src="/media/atelier.webp" alt="Ilustrasi dua rakan niaga meneliti kemasan beg denim." fetchPriority="high" width="852" height="594" />
      </picture>
      <div className="atelier-copy">
        <span className="gold-rule" aria-hidden="true" />
        <h1>Koleksi &amp;<br /> komuniti <i>D’Herbs</i></h1>
        <div className="hero-actions">
          <Link className="porcelain-button" to="/koleksi">Teroka koleksi</Link>
          <Link className="light-link" to="/rakan-niaga">Kenali rakan niaga <span aria-hidden="true">→</span></Link>
        </div>
      </div>
    </section>
    <section className="atelier-tiles" aria-label="Pilihan D’Herbs">
      <Link to="/koleksi"><img src="/media/denim.webp" alt="" /><span>Samma Denim Bag</span><b aria-hidden="true">↗</b></Link>
      <Link to="/akademi"><img src="/media/akademi.webp" alt="" /><span>D’Herbs Academy</span><b aria-hidden="true">↗</b></Link>
    </section>
  </article>
}

export function PartnerInfo({ academy = false }: { academy?: boolean }) {
  return <article className="partner-page">
    <img src={academy ? "/media/akademi.webp" : "/media/atelier.webp"} alt="" />
    <section><span className="gold-rule" aria-hidden="true" />
      <h1>{academy ? "D’Herbs Academy" : "Rakan niaga D’Herbs"}</h1>
      <p>{academy ? "Panduan ringkas untuk mengurus pesanan pertama anda." : "Pilih cara anda mengurus produk dan melayani pelanggan."}</p>
      {academy ? <>
        <details open><summary>1. Pilih cara memenuhi pesanan</summary><p>Ejen membeli stok untuk dijual sendiri. Bagi dropship, isi maklumat penerima supaya Rumah boleh mengurus penghantaran.</p></details>
        <details><summary>2. Semak sebelum menghantar</summary><p>Semak produk, kuantiti dan jumlah resit dalam troli. Untuk dropship, semak juga nombor telefon dan alamat penerima.</p></details>
        <details><summary>3. Baca prestasi anda</summary><p>Pilih bulan di Ringkasan. Bandingkan jualan dengan margin dan lihat pesanan yang masih menunggu bayaran.</p></details>
      </> : <>
        <details open><summary>Ejen dan pemegang stok</summary><p>Beli stok melalui troli. Selepas Rumah mengesahkan bayaran, kuantiti yang diterima dipaparkan dalam Stok. Harga belian bergantung pada jumlah resit.</p></details>
        <details><summary>Dropship</summary><p>Hantar pesanan pelanggan kepada Rumah. Anda boleh menyemak status bayaran dan penghantaran dalam portal.</p></details>
      </>}
      <Link className="solid-link" to={academy ? "/ringkasan" : "/masuk?mod=daftar"}>{academy ? "Buka portal" : "Daftar rakan niaga"} →</Link>
    </section>
  </article>
}
