import { useEffect, useState } from 'react'
import { Search } from 'lucide-react'
import api, { errorMessage } from '../api/client'
import useLiveTick from '../components/useLiveTick'
import PageHeader from '../components/PageHeader'
import Select from '../components/Select'
import Pagination from '../components/Pagination'

const ROLES = [
  { key: '', label: 'All users' },
  { key: 'municipal_admin', label: 'LGU administrator' },
  { key: 'barangay_admin', label: 'Barangay administrators' },
  { key: 'distribution_personnel', label: 'Distribution staff' },
  { key: 'resident', label: 'Residents' },
]
const ROLE_LABEL = {
  municipal_admin: 'LGU admin',
  barangay_admin: 'Barangay admin',
  distribution_personnel: 'Staff',
  resident: 'Resident',
}
const fmt = (d) => new Date(d).toLocaleString('en-PH', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit', second: '2-digit' })

/**
 * Audit trail: every change made in the system (approvals, edits, releases, stock changes,
 * account changes, sign-ins), who made it and when. Entries cannot be edited or deleted.
 */
export default function ActivityLog() {
  const [barangays, setBarangays] = useState([])
  const [filters, setFilters] = useState({ role: '', barangay_id: '', search: '', from: '', to: '' })
  const [page, setPage] = useState(1)
  const [list, setList] = useState(null)
  const [error, setError] = useState('')

  useEffect(() => { api.get('/admin/barangays').then((r) => setBarangays(r.data)).catch(() => {}) }, [])

  const params = Object.fromEntries(Object.entries({ ...filters, page }).filter(([, v]) => v !== ''))
  const load = () => api.get('/admin/activity-logs', { params })
    .then((r) => { setList(r.data); setError('') })
    .catch((err) => setError(errorMessage(err)))
  useEffect(() => { load() }, [JSON.stringify(params)])
  const tick = useLiveTick()
  useEffect(() => { if (tick && page === 1) load() }, [tick])

  const set = (key) => (e) => { setFilters((f) => ({ ...f, [key]: e.target.value })); setPage(1) }
  const reset = () => { setFilters({ role: '', barangay_id: '', search: '', from: '', to: '' }); setPage(1) }

  return (
    <>
      <PageHeader title="Activity Log"
                  subtitle="Every change made in ReliefConnect, who made it, and when. Entries are kept for audit and cannot be edited." />

      {error && <div className="alert alert-danger py-2 small">{error}</div>}

      <section className="rc-card">
        <div className="d-flex flex-wrap gap-2 align-items-end mb-3">
          <div>
            <label className="rc-label" htmlFor="al-role">User</label>
            <Select id="al-role" className="form-select form-select-sm" style={{ width: 190 }} value={filters.role} onChange={set('role')}>
              {ROLES.map((r) => <option key={r.key} value={r.key}>{r.label}</option>)}
            </Select>
          </div>
          <div>
            <label className="rc-label" htmlFor="al-brgy">Barangay</label>
            <Select id="al-brgy" className="form-select form-select-sm" style={{ width: 170 }} value={filters.barangay_id} onChange={set('barangay_id')}>
              <option value="">All barangays</option>
              {barangays.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
            </Select>
          </div>
          <div>
            <label className="rc-label" htmlFor="al-from">From</label>
            <input id="al-from" type="date" className="form-control form-control-sm" value={filters.from} onChange={set('from')} />
          </div>
          <div>
            <label className="rc-label" htmlFor="al-to">To</label>
            <input id="al-to" type="date" className="form-control form-control-sm" value={filters.to} min={filters.from || undefined} onChange={set('to')} />
          </div>
          <div className="position-relative" style={{ width: 240 }}>
            <Search size={14} className="position-absolute text-secondary" style={{ left: 10, top: 9 }} />
            <input className="form-control form-control-sm ps-4" placeholder="Search name or action" aria-label="Search"
                   value={filters.search} onChange={set('search')} />
          </div>
          <button className="btn btn-sm btn-light" onClick={reset}>Reset</button>
        </div>

        <div className="table-responsive">
          <table className="rc-table">
            <thead>
              <tr><th>Date and time</th><th>User</th><th>Role</th><th>Barangay</th><th>Action</th><th>IP address</th></tr>
            </thead>
            <tbody>
              {list?.data.map((l) => (
                <tr key={l.id}>
                  <td className="muted text-nowrap">{fmt(l.at)}</td>
                  <td className="fw-semibold">{l.user ?? '—'}</td>
                  <td>{ROLE_LABEL[l.role] ?? l.role ?? '—'}</td>
                  <td>{l.barangay ?? 'Municipal'}</td>
                  <td>{l.description}</td>
                  <td className="muted">{l.ip_address ?? '—'}</td>
                </tr>
              ))}
              {list?.data.length === 0 && (
                <tr><td colSpan={6} className="text-center muted py-4">No activity found for these filters.</td></tr>
              )}
            </tbody>
          </table>
        </div>
        <Pagination meta={list} onPage={setPage} />
      </section>
    </>
  )
}
