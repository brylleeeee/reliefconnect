import { useEffect, useState } from 'react'
import { CheckCircle2, Search } from 'lucide-react'
import api, { errorMessage } from '../../api/client'
import useLiveTick from '../../components/useLiveTick'
import PageHeader from '../../components/PageHeader'
import Modal from '../../components/Modal'
import Select from '../../components/Select'
import Pagination from '../../components/Pagination'
import useSummary from './useSummary'

const TABS = [
  { key: 'open', label: 'Open' },
  { key: 'resolved', label: 'Resolved' },
  { key: 'all', label: 'All' },
]
const FROM = [
  { key: '', label: 'Everyone' },
  { key: 'resident', label: 'Residents' },
  { key: 'distribution_personnel', label: 'Distribution staff' },
]
const fmt = (d) => (d ? new Date(d).toLocaleString('en-PH', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' }) : '—')

function ReportStatus({ status }) {
  return status === 'resolved'
    ? <span className="rc-status approved">Resolved</span>
    : <span className="rc-status unscheduled">Open</span>
}

/**
 * Problem reports sent from the mobile app: complaints from residents (Report a Problem)
 * and field problems from distribution staff (Assistant). Resolving one notifies whoever sent it.
 */
export default function ProblemReports() {
  const [summary, reloadSummary] = useSummary()
  const [status, setStatus] = useState('open')
  const [from, setFrom] = useState('')
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const [list, setList] = useState(null)
  const [viewing, setViewing] = useState(null)
  const [note, setNote] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const load = () => api.get('/barangay/support-reports', {
    params: { status, from: from || undefined, search: search || undefined, page },
  }).then((r) => {
    // Resolving the last report on a page leaves it empty: go back one page
    if (r.data.reports.data.length === 0 && page > 1) setPage(page - 1)
    else setList(r.data.reports)
  }).catch((err) => setError(errorMessage(err)))
  useEffect(() => { load() }, [status, from, search, page])
  const tick = useLiveTick()
  useEffect(() => { if (tick) load() }, [tick])

  const open = (r) => { setViewing(r); setNote(''); setError('') }
  const close = () => { setViewing(null); setNote(''); setError('') }

  const resolve = async () => {
    setBusy(true); setError('')
    try {
      const r = await api.post(`/barangay/support-reports/${viewing.id}/resolve`, { note: note.trim() || null })
      setNotice(`${r.data.message} ${viewing.reporter?.name ?? 'The sender'} was notified in the app.`)
      close(); load(); reloadSummary()
    } catch (err) {
      setError(errorMessage(err))
    } finally { setBusy(false) }
  }

  return (
    <>
      <PageHeader title="Problem Reports"
                  subtitle={`Problems reported by residents and distribution staff of Barangay ${summary?.barangay ?? ''} through the mobile app`} />

      {notice && (
        <div className="alert alert-success py-2 small d-flex align-items-center gap-2"><CheckCircle2 size={16} /> {notice}</div>
      )}
      {error && !viewing && <div className="alert alert-danger py-2 small">{error}</div>}

      <div className="rc-tabs mb-3" role="tablist">
        {TABS.map((t) => (
          <button key={t.key} role="tab" aria-selected={status === t.key} className={status === t.key ? 'active' : ''}
                  onClick={() => { setStatus(t.key); setPage(1) }}>
            {t.label}{t.key === 'open' && summary?.reports_open ? ` (${summary.reports_open})` : ''}
          </button>
        ))}
      </div>

      <section className="rc-card">
        <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
          <p className="small text-secondary mb-0">
            {status === 'open'
              ? 'Oldest first. Resolving a report notifies the resident or staff member who sent it.'
              : 'Most recent first.'}
          </p>
          <div className="d-flex gap-2 align-items-center">
            <Select className="form-select form-select-sm" style={{ width: 170 }} aria-label="Reported by"
                    value={from} onChange={(e) => { setFrom(e.target.value); setPage(1) }}>
              {FROM.map((f) => <option key={f.key} value={f.key}>{f.label}</option>)}
            </Select>
            <div className="position-relative" style={{ width: 240 }}>
              <Search size={14} className="position-absolute text-secondary" style={{ left: 10, top: 9 }} />
              <input className="form-control form-control-sm ps-4" placeholder="Search name, category or message" aria-label="Search"
                     value={search} onChange={(e) => { setSearch(e.target.value); setPage(1) }} />
            </div>
          </div>
        </div>
        <div className="table-responsive">
          <table className="rc-table">
            <thead>
              <tr>
                <th>Submitted</th><th>From</th><th>Reported by</th><th>Category</th><th>Message</th>
                <th>Status</th><th />
              </tr>
            </thead>
            <tbody>
              {list?.data.map((r) => (
                <tr key={r.id}>
                  <td className="muted text-nowrap">{fmt(r.submitted_at)}</td>
                  <td>{r.from}</td>
                  <td>
                    <div className="fw-semibold">{r.reporter?.name ?? '—'}</div>
                    {r.household?.reference_number && <div className="small text-secondary">{r.household.reference_number} · {r.household.purok}</div>}
                  </td>
                  <td>{r.category}</td>
                  <td className="text-truncate" style={{ maxWidth: 280 }} title={r.message}>{r.message}</td>
                  <td><ReportStatus status={r.status} /></td>
                  <td className="text-end">
                    <button className="btn btn-sm btn-rc-outline" onClick={() => open(r)}>{r.status === 'open' ? 'Review' : 'View'}</button>
                  </td>
                </tr>
              ))}
              {list?.data.length === 0 && (
                <tr><td colSpan={7} className="text-center muted py-4">
                  {status === 'open' ? 'No open reports. Reports sent from the mobile app will appear here.' : 'No reports here.'}
                </td></tr>
              )}
            </tbody>
          </table>
        </div>
        <Pagination meta={list} onPage={setPage} />
      </section>

      {viewing && (
        <Modal title={`Report: ${viewing.category}`} size="lg" onClose={close}>
          <div className="rc-detail-grid mb-3">
            <div><div className="rc-label">From</div>{viewing.from}</div>
            <div><div className="rc-label">Reported by</div>{viewing.reporter?.name ?? '—'}</div>
            <div><div className="rc-label">Contact</div>{viewing.reporter?.phone ?? '—'}</div>
            {viewing.household && (
              <div><div className="rc-label">Household</div>{viewing.household.household_head} · {viewing.household.reference_number ?? 'no reference no.'}</div>
            )}
            {viewing.event && <div><div className="rc-label">Distribution event</div>{viewing.event}</div>}
            <div><div className="rc-label">Submitted</div>{fmt(viewing.submitted_at)}</div>
            <div><div className="rc-label">Status</div><ReportStatus status={viewing.status} /></div>
          </div>

          <div className="alert alert-light border py-2 small mb-3" style={{ whiteSpace: 'pre-wrap' }}>
            <b>Message:</b> {viewing.message}
          </div>

          {viewing.status === 'resolved' ? (
            <div className="alert alert-success py-2 small mb-0">
              Resolved {fmt(viewing.resolved_at)}{viewing.resolver ? ` by ${viewing.resolver}` : ''}.
              {viewing.resolution_note && <><br /><b>Note:</b> {viewing.resolution_note}</>}
            </div>
          ) : (
            <>
              <label className="rc-label" htmlFor="pr-note">Resolution note (optional, shown to the sender)</label>
              <textarea id="pr-note" className="form-control mb-2" rows={2} maxLength={255}
                        placeholder="e.g. The missing rice pack was delivered to your house on Nov 30."
                        value={note} onChange={(e) => setNote(e.target.value)} />
              {error && <div className="alert alert-danger py-2 small">{error}</div>}
              <div className="d-flex justify-content-end gap-2">
                <button className="btn btn-light" onClick={close}>Cancel</button>
                <button className="btn btn-rc" disabled={busy} onClick={resolve}>
                  {busy ? 'Saving…' : 'Mark as Resolved'}
                </button>
              </div>
            </>
          )}
        </Modal>
      )}
    </>
  )
}
