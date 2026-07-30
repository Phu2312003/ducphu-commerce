import { useEffect, useState } from 'react'
import { Activity, Clock, ShieldCheck } from 'lucide-react'
import type { AdminActivityLog, AdminSession } from '../../../types'
import { adminService } from '../../services/admin'
import { PageLoader } from '../../components/shared/PageLoader'
import { formatDateTime } from '../../utils/format'
import { getErrorMessage } from '../../utils/error'

export function ActivityPage() {
  const [activities, setActivities] = useState<AdminActivityLog[]>([])
  const [sessions, setSessions] = useState<AdminSession[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => {
    const load = async () => {
      try {
        const response = await adminService.activity()
        setActivities(response.activities)
        setSessions(response.sessions)
      } catch (err) {
        setError(getErrorMessage(err, 'Không thể tải hoạt động admin.'))
      } finally {
        setLoading(false)
      }
    }

    void load()
  }, [])

  if (loading) return <PageLoader />
  if (error) return <div className="rounded-3xl bg-red-50 p-6 text-red-600">{error}</div>

  return (
    <div className="grid gap-6 xl:grid-cols-[1.2fr_0.8fr]">
      <section className="rounded-[2rem] bg-white p-6 shadow-sm">
        <div className="mb-5 flex items-center gap-3">
          <span className="flex h-11 w-11 items-center justify-center rounded-2xl bg-blue-100 text-blue-700">
            <Activity className="h-5 w-5" />
          </span>
          <div>
            <h2 className="text-xl font-bold text-slate-900">Lịch sử cập nhật</h2>
            <p className="text-sm text-slate-500">Các thao tác admin gần đây trong hệ thống.</p>
          </div>
        </div>

        <div className="space-y-3">
          {activities.map((item) => (
            <div key={item.id} className="rounded-2xl border border-slate-100 p-4">
              <div className="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                <div>
                  <p className="font-semibold text-slate-900">{item.summary}</p>
                  <p className="mt-1 text-sm text-slate-500">
                    {item.admin_name || 'Hệ thống'}{' '}
                    {item.entity_type
                      ? `• ${item.entity_type}${item.entity_id ? ` #${item.entity_id}` : ''}`
                      : ''}
                  </p>
                </div>
                <span className="shrink-0 rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">
                  {item.action}
                </span>
              </div>
              <p className="mt-3 text-xs uppercase tracking-[0.2em] text-slate-400">
                {formatDateTime(item.created_at)}
              </p>
            </div>
          ))}

          {activities.length === 0 && (
            <p className="rounded-2xl bg-slate-50 p-4 text-sm text-slate-500">
              Chưa có hoạt động nào.
            </p>
          )}
        </div>
      </section>

      <section className="rounded-[2rem] bg-white p-6 shadow-sm">
        <div className="mb-5 flex items-center gap-3">
          <span className="flex h-11 w-11 items-center justify-center rounded-2xl bg-emerald-100 text-emerald-700">
            <ShieldCheck className="h-5 w-5" />
          </span>
          <div>
            <h2 className="text-xl font-bold text-slate-900">Phiên đăng nhập</h2>
            <p className="text-sm text-slate-500">Thời điểm đăng nhập và hoạt động gần nhất.</p>
          </div>
        </div>

        <div className="space-y-3">
          {sessions.map((session) => (
            <div key={session.id} className="rounded-2xl border border-slate-100 p-4">
              <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                  <p className="truncate font-semibold text-slate-900">
                    {session.admin_name || session.admin_email}
                  </p>
                  <p className="truncate text-sm text-slate-500">
                    {session.ip_address || 'Không rõ IP'}
                  </p>
                </div>
                <span
                  className={`shrink-0 rounded-full px-3 py-1 text-xs font-semibold ${session.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600'}`}
                >
                  {session.is_active ? 'Đang hoạt động' : 'Đã thoát'}
                </span>
              </div>
              <div className="mt-3 space-y-1 text-sm text-slate-500">
                <p className="flex items-center gap-2">
                  <Clock className="h-4 w-4" /> Vào: {formatDateTime(session.started_at)}
                </p>
                <p>Lần cuối: {formatDateTime(session.last_seen_at)}</p>
                {session.ended_at && <p>Thoát: {formatDateTime(session.ended_at)}</p>}
              </div>
            </div>
          ))}

          {sessions.length === 0 && (
            <p className="rounded-2xl bg-slate-50 p-4 text-sm text-slate-500">
              Chưa có phiên đăng nhập nào.
            </p>
          )}
        </div>
      </section>
    </div>
  )
}
