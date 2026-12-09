import type { DB, PayStatus } from "./store"

const klDate = new Intl.DateTimeFormat("sv-SE", {
  timeZone: "Asia/Kuala_Lumpur", year: "numeric", month: "2-digit", day: "2-digit",
})
export function localDay(at: string | Date) {
  return klDate.format(new Date(at))
}

export function accountPerformance(db: DB, id: string) {
  const events: { day: string; revenue?: number; margin: number; customer: string }[] = []
  for (const sale of db.sales) {
    if (sale.agentId === id) events.push({
      day: localDay(sale.at), revenue: sale.revenue, margin: sale.amount,
      customer: sale.customerRef?.trim().toLowerCase() ?? "",
    })
  }
  for (const line of db.dropships) {
    if (line.agentId !== id || line.status === "menunggu-bayaran") continue
    const digits = line.phone.replace(/\D/g, "").replace(/^0/, "60")
    events.push({ day: localDay(line.confirmedAt ?? line.at), revenue: line.housePrice + line.margin, margin: line.margin, customer: digits })
  }
  return events
}

export function monthlyPerformance(events: ReturnType<typeof accountPerformance>, month: string) {
  let revenue = 0, margin = 0
  const customers = new Set<string>()
  const weeks = [0, 0, 0, 0, 0]
  let missingRevenue = false
  for (const event of events) {
    if (!event.day.startsWith(month + "-")) continue
    const week = Math.floor((Number(event.day.slice(-2)) - 1) / 7)
    if (event.revenue === undefined) missingRevenue = true
    else {
      revenue += event.revenue
      weeks[week] += event.revenue
    }
    margin += event.margin
    if (event.customer) customers.add(event.customer)
  }
  return { revenue, margin, customers: customers.size, weeks, missingRevenue }
}

export function accountOrders(db: DB, id: string) {
  const receipts = new Map<string, { id: string; name: string; status: PayStatus; quantity: number; total: number; at: string; shipping: boolean }>()
  function add(row: NonNullable<ReturnType<typeof receipts.get>>) {
    const existing = receipts.get(row.id)
    if (existing) { existing.quantity += row.quantity; existing.total += row.total }
    else receipts.set(row.id, row)
  }
  for (const order of db.orders) {
    if (order.buyerId !== id && order.supplierId !== id) continue
    add({ id: order.receiptId ?? order.id, name: order.buyerId === id ? "Belian stok" : "Pesanan inventori", at: order.at,
      quantity: order.qty, total: order.price * order.qty, status: order.status, shipping: false })
  }
  for (const order of db.dropships) {
    if (order.agentId !== id) continue
    add({ id: order.receiptId ?? order.id, name: order.customer, at: order.at, quantity: order.qty,
      total: order.housePrice, status: order.status, shipping: true })
  }
  return [...receipts.values()].sort((a, b) => b.at.localeCompare(a.at))
}
