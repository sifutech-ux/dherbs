import { useState, type FormEvent } from "react"
import { Link, Navigate, useSearchParams } from "react-router-dom"
import { useHouse } from "./session"
import { rumahCall } from "./remote"
import { accountOrders, accountPerformance, localDay, monthlyPerformance } from "./dashboardData"
import { saveDemoTarget } from "./store"

const currency = (value: number) => "RM" + value.toLocaleString("ms-MY", { maximumFractionDigits: 2 })
const monthName = (month: string) => new Intl.DateTimeFormat("ms-MY", { month: "long", year: "numeric", timeZone: "UTC" }).format(new Date(month + "-01T12:00:00Z"))
const filters = { semua: "Semua", bayaran: "Menunggu bayaran", hantar: "Sedia dihantar", stok: "Stok disahkan" }
type Receipt = ReturnType<typeof accountOrders>[number]
function matches(row: Receipt, filter: string) {
  if (filter === "bayaran") return row.status === "menunggu-bayaran"
  if (filter === "hantar") return row.shipping && row.status === "disahkan"
  if (filter === "stok") return !row.shipping && row.status === "disahkan"
  return true
}
function LoadingAccount() {
  const { catalogReady, refresh, leave } = useHouse()
  return <div className="dash-main"><p role="status">{catalogReady ? "Rekod akaun belum dapat dimuatkan." : "Memuatkan rekod akaun…"}</p>
    {catalogReady && <p><button onClick={refresh}>Cuba semula</button> <button onClick={leave}>Masuk semula</button></p>}</div>
}

export function Dashboard() {
  const { db, session, refresh } = useHouse()
  const currentMonth = localDay(new Date()).slice(0, 7)
  const [month, setMonth] = useState(session?.demo && session.id === "contoh-portal" ? "2026-11" : currentMonth)
  const [editing, setEditing] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState("")
  const member = db.agents.find(item => item.id === session?.id)
  if (!member || !session) return <LoadingAccount />
  if (member.rank === "rumah") return <Navigate to="/pesanan" replace />
  const events = accountPerformance(db, member.id)
  const months = new Set([currentMonth, month, ...Object.keys(member.targets ?? {}), ...events.map(event => event.day.slice(0, 7))])
  const stats = monthlyPerformance(events, month)
  const orders = accountOrders(db, member.id)
  const statuses = member.rank === "dropship" ? ["bayaran", "hantar"] as const : ["bayaran", "stok"] as const
  const target = member.targets?.[month] ?? 0
  const progress = target > 0 ? Math.round(stats.revenue * 100 / target) : 0
  const max = Math.max(...stats.weeks, 1)
  async function saveTarget(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (busy || !session) return
    const amount = Number(new FormData(event.currentTarget).get("amount"))
    setBusy(true)
    const result = session.demo ? saveDemoTarget(session.id, month, amount) : await rumahCall("sasaran", { month, amount }, session.token)
    setBusy(false)
    if (!result.ok) { setError(result.error); return }
    setError(""); setEditing(false); refresh()
  }
  return <article className="dash-main">
    <header className="dash-title"><h1>Prestasi saya</h1><select aria-label="Bulan prestasi" value={month} onChange={event => { setMonth(event.target.value); setEditing(false); setError("") }}>
      {[...months].sort().reverse().map(value => <option key={value} value={value}>{monthName(value)}</option>)}</select></header>
    <section className="stats-row" aria-label="Prestasi bulanan">
      <div><span>Jualan disahkan</span><strong>{currency(stats.revenue)}</strong></div>
      <div><span>Margin disahkan</span><strong>{currency(stats.margin)}</strong></div>
      <div><span title="Pelanggan unik dengan rujukan pelanggan dalam jualan yang disahkan">Pelanggan dikenal pasti</span><strong>{stats.customers}</strong></div>
    </section>
    {stats.missingRevenue && <p className="subtle">Sebahagian rekod lama hanya mempunyai nilai margin. Jumlah jualan merangkumi rekod dengan harga yang tersedia.</p>}
    <div className="dash-panels">
      <section className="trend-panel"><h2>Jualan mingguan</h2><span className="gold-rule" aria-hidden="true" />
        <div className="weekly-bars" aria-label="Jumlah jualan mengikut minggu">
          {stats.weeks.slice(0, new Date(Number(month.slice(0, 4)), Number(month.slice(5)), 0).getDate() > 28 ? 5 : 4).map((amount, i) =>
            <div key={i} className="bar-column"><small>{currency(amount)}</small><div className="bar-track"><span style={{ height: (amount * 100 / max) + "%" }} /></div><b>M{i + 1}</b></div>
          )}
        </div>
      </section>
      <section className="queue-panel"><h2>Pesanan untuk diurus</h2><span className="gold-rule" aria-hidden="true" />
        {statuses.map(filter => <Link key={filter} to={"/pesanan-saya?status=" + filter}><i className={"status-dot " + filter} />{filters[filter]}<strong>{orders.filter(row => matches(row, filter)).length}</strong><span aria-hidden="true">›</span></Link>)}
      </section>
    </div>
    <section className="target-panel"><h2>Sasaran jualan</h2>
      {editing ? <form onSubmit={saveTarget}><label>Sasaran bulanan (RM) <input name="amount" type="number" min="0" max="100000000" step="0.01" required defaultValue={target || ""} /></label><button disabled={busy}>Simpan</button><button type="button" onClick={() => setEditing(false)}>Batal</button></form> :
        <>{target > 0 && <div className="goal-line"><span>{currency(stats.revenue)} / {currency(target)}</span><progress value={Math.min(progress, 100)} max="100" /><b>{progress}%</b></div>}
          <button onClick={() => setEditing(true)}>{target ? "Ubah sasaran" : "Tetapkan sasaran"}</button></>}
      {error && <p role="alert">{error}</p>}
    </section>
  </article>
}

export function MemberOrders() {
  const { db, session } = useHouse()
  const [params, setParams] = useSearchParams()
  const member = db.agents.find(item => item.id === session?.id)
  if (!member) return <LoadingAccount />
  if (member.rank === "rumah") return <Navigate to="/pesanan" replace />
  const selected = params.get("status") ?? "semua"
  const rows = accountOrders(db, member.id).filter(order => matches(order, selected))
  return <article className="dash-main">
    <header className="dash-title"><h1>Pesanan saya</h1><Link className="solid-link" to="/kedai">Buat pesanan</Link></header>
    <label className="filter-orders">Status <select value={selected} onChange={event => setParams({ status: event.target.value })}>{Object.entries(filters).filter(([key]) => member.rank === "dropship" ? key !== "stok" : key !== "hantar").map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select></label>
    {rows.length === 0 ? <p className="empty-orders">Tiada pesanan untuk pilihan ini.</p> :
      <ul className="member-orders">{rows.map(row => <li key={row.id}><div><strong>{row.name}</strong><small>{localDay(row.at)} · {row.quantity} unit · {row.id}</small></div><div><b>{currency(row.total)}</b><small>{row.status === "menunggu-bayaran" ? filters.bayaran : row.status === "dihantar" ? "Dihantar" : row.shipping ? filters.hantar : filters.stok}</small></div></li>)}</ul>}
  </article>
}
