import { useEffect, useState } from "react"
import { Link, NavLink, Outlet, useLocation } from "react-router-dom"
import { useCart } from "./cart"
import { useHouse } from "./session"
import { rankLabel } from "./catalog"

const partnerNav = [
  ["/ringkasan", "Ringkasan"], ["/pesanan-saya", "Pesanan"], ["/stok", "Stok"],
  ["/dompet", "Dompet"], ["/akademi", "Akademi"], ["/kedai", "Kedai"], ["/troli", "Troli"],
]
const houseNav = [["/pesanan", "Pesanan"], ["/akademi", "Akademi"]]
const contoh = [
  ["contoh-portal", "Alya · Prestasi"], ["farah", "Farah · Inventori"], ["hana", "Hana · Ejen"],
  ["rizal", "Rizal · Dropship"], ["rumah", "Rumah"],
]

export function Frame() {
  const { session, db, leave, enter } = useHouse()
  const { count } = useCart()
  const { pathname, search } = useLocation()
  const [opened, setOpened] = useState("")
  const locationKey = pathname + search
  const menuOpen = opened === locationKey
  const member = db.agents.find(item => item.id === session?.id)
  const house = member?.rank === "rumah"
  const portal = Boolean(session) && !["/", "/koleksi", "/rakan-niaga", "/masuk"].includes(pathname)
  const rooms = house ? houseNav : partnerNav
  const portalPath = house ? "/pesanan" : "/ringkasan"
  useEffect(() => {
    document.title = pathname === "/" ? "D’Herbs · Koleksi & komuniti" : (rooms.find(([path]) => path === pathname)?.[1] ?? "D’Herbs") + " · Portal D’Herbs"
    window.scrollTo(0, 0)
  }, [pathname, rooms])

  function navItem([to, label]: string[]) {
    return <NavLink key={to} to={to} onClick={() => setOpened("")}>{label}{to === "/troli" && count > 0 ? ` (${count})` : ""}</NavLink>
  }
  return <div className={"dherbs-site app-modern" + (portal ? " in-portal" : "")}>
    <a href="#isi" className="skip">Langkau ke kandungan</a>
    {portal && <aside className="portal-side">
      <Link className="wordmark" to="/">D’Herbs</Link><p>Portal {member ? rankLabel(member.rank).toLowerCase() : "ahli"}</p>
      <span className="gold-rule" aria-hidden="true" />
      <nav aria-label="Portal desktop">{rooms.map(navItem)}</nav><button onClick={leave}>Keluar</button>
    </aside>}
    <header className="brand-bar">
      <Link className="wordmark" to="/">D’Herbs</Link>
      <nav className="public-links" aria-label="Laman utama"><Link to="/koleksi">Koleksi</Link><Link to="/rakan-niaga">Rakan niaga</Link></nav>
      <div className="header-actions">
        {portal ? <span>Portal {member ? rankLabel(member.rank).toLowerCase() : "ahli"}</span> :
          <Link className="portal-entry" to={session ? portalPath : "/masuk"}>{session ? "Portal saya" : "Masuk portal"}</Link>}
        <button type="button" className="menu-toggle" aria-label="Menu navigasi" aria-expanded={menuOpen} onClick={() => setOpened(menuOpen ? "" : locationKey)}><span /><span /></button>
      </div>
    </header>
    {menuOpen && <nav className="mobile-menu" aria-label="Menu tambahan">
      {(portal ? rooms : [["/koleksi", "Koleksi"], ["/rakan-niaga", "Rakan niaga"], ["/akademi", "Akademi"]]).map(navItem)}
      {session && <button onClick={() => { setOpened(""); leave() }}>Keluar</button>}
    </nav>}
    <div className="frame-body">
      {session?.demo && <div className="preview-strip"><label>Data contoh <select aria-label="Akaun contoh" value={session.id} onChange={e => enter({ id: e.target.value, demo: true })}>{contoh.map(([id, name]) => <option key={id} value={id}>{name}</option>)}</select></label></div>}
      <main id="isi"><Outlet /></main>
      {!portal && <footer className="brand-footer"><Link className="wordmark" to="/">D’Herbs</Link><Link to="/rakan-niaga">Rakan niaga</Link><Link to="/akademi">Akademi</Link></footer>}
    </div>
    {portal && <nav className="mobile-dock" aria-label="Portal mudah alih">{rooms.slice(0, 3).map(navItem)}<button aria-expanded={menuOpen} onClick={() => { setOpened(menuOpen ? "" : locationKey); window.scrollTo(0, 0) }}>Lagi</button></nav>}
  </div>
}
