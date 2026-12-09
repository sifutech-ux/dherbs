import type { Product } from "./catalog"
import type { DB } from "./store"

export type RemoteAgent = { id: string; name: string; rank: string }

type RemoteOk = {
  ok: true
  token?: string
  agent?: RemoteAgent
  db?: DB
  products?: Product[]
  tier?: string
  total?: number
  receiptId?: string
  rumah?: boolean
  setupAvailable?: boolean
  error?: never
}

type RemoteFail = { ok: false; error: string }

export async function rumahCall(
  action: string,
  body: Record<string, unknown> = {},
  token?: string,
): Promise<RemoteOk | RemoteFail> {
  const readOnly = ["status", "state", "katalog"].includes(action)
  try {
    const response = await fetch(`/api/index.php?action=${encodeURIComponent(action)}`, {
      method: readOnly ? "GET" : "POST",
      headers: {
        ...(readOnly ? {} : { "Content-Type": "application/json" }),
        ...(token ? { "X-Dherbs-Token": token } : {}),
      },
      body: readOnly ? undefined : JSON.stringify(body),
      signal: AbortSignal.timeout(15000),
    })
    const payload = (await response.json()) as RemoteOk | RemoteFail
    if (payload?.ok === false && typeof payload.error === "string") return payload
    if (response.ok && payload?.ok === true) return payload
  } catch {
    return { ok: false, error: "Sambungan ke kedai terganggu. Cuba semula." }
  }
  return { ok: false, error: "Kedai tidak dapat memproses permintaan. Cuba semula." }
}
