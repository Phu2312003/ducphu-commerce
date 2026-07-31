import { useEffect, useState } from 'react'
import { Mail, Send } from 'lucide-react'
import { toast } from 'sonner'
import type { ContactItem } from '../../../types'
import { adminService } from '../../services/admin'
import { Button } from '../../components/shared/Button'
import { Input } from '../../components/shared/Input'
import { PageLoader } from '../../components/shared/PageLoader'
import { formatDateTime } from '../../utils/format'
import { getErrorMessage } from '../../utils/error'

const emptyReply = { subject: '', message: '' }

export function ContactsManagePage() {
  const [items, setItems] = useState<ContactItem[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [replyingId, setReplyingId] = useState<string | null>(null)
  const [replyForm, setReplyForm] = useState(emptyReply)
  const [sending, setSending] = useState(false)

  const loadData = async () => {
    setLoading(true)
    try {
      const response = await adminService.contacts()
      setItems(response.items)
      setError('')
    } catch (err) {
      setError(getErrorMessage(err, 'Không thể tải liên hệ.'))
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    void loadData()
  }, [])

  const updateStatus = async (id: string, status: string) => {
    try {
      await adminService.updateContact(id, status)
      await loadData()
    } catch (err) {
      toast.error(getErrorMessage(err, 'Không thể cập nhật trạng thái liên hệ.'))
    }
  }

  const openReply = (item: ContactItem) => {
    setReplyingId(item.id)
    setReplyForm({
      subject: item.subject ? `Re: ${item.subject}` : 'Phản hồi liên hệ từ DucPhu Commerce',
      message: '',
    })
  }

  const sendReply = async (event: React.FormEvent, id: string) => {
    event.preventDefault()
    setSending(true)
    try {
      const response = await adminService.replyContact(id, replyForm)
      setItems((current) => current.map((item) => (item.id === id ? response.contact : item)))
      setReplyingId(null)
      setReplyForm(emptyReply)
      toast.success(
        response.reply.mail_status === 'sent'
          ? 'Đã gửi phản hồi email.'
          : 'Đã lưu phản hồi, nhưng email gửi thất bại.'
      )
    } catch (err) {
      toast.error(getErrorMessage(err, 'Không thể gửi phản hồi liên hệ.'))
    } finally {
      setSending(false)
    }
  }

  if (loading) return <PageLoader />
  if (error) return <div className="rounded-3xl bg-red-50 p-6 text-red-600">{error}</div>

  return (
    <div className="space-y-4">
      {items.map((item) => (
        <div key={item.id} className="rounded-[2rem] bg-white p-6 shadow-sm">
          <div className="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
            <div className="min-w-0">
              <h2 className="text-xl font-bold text-slate-900">{item.name}</h2>
              <p className="text-sm text-slate-500">
                {item.email || 'Chưa có email'} {item.phone ? `• ${item.phone}` : ''}
              </p>
              <p className="mt-1 text-xs uppercase tracking-[0.2em] text-slate-400">
                {formatDateTime(item.created_at)}
              </p>
              <div className="mt-3 flex flex-wrap gap-2 text-xs font-semibold">
                <span className="rounded-full bg-slate-100 px-3 py-1 text-slate-600">
                  Mail: {item.mail_status || 'pending'}
                </span>
                {item.last_replied_at && (
                  <span className="rounded-full bg-emerald-50 px-3 py-1 text-emerald-700">
                    Đã phản hồi
                  </span>
                )}
              </div>
            </div>
            <div className="flex flex-col gap-2 sm:flex-row">
              <select
                value={item.status}
                onChange={(event) => void updateStatus(item.id, event.target.value)}
                className="rounded-xl border border-slate-200 px-4 py-2 text-sm"
              >
                <option value="new">Mới</option>
                <option value="processing">Đang xử lý</option>
                <option value="resolved">Đã giải quyết</option>
                <option value="closed">Đóng</option>
              </select>
              <Button
                type="button"
                variant="secondary"
                onClick={() => openReply(item)}
                disabled={!item.email}
              >
                <Mail className="h-4 w-4" />
                <span>Phản hồi</span>
              </Button>
            </div>
          </div>

          <div className="mt-4 rounded-2xl bg-slate-50 p-4">
            <p className="text-sm font-semibold text-slate-900">
              {item.subject || 'Không có chủ đề'}
            </p>
            <p className="mt-3 whitespace-pre-line text-sm leading-6 text-slate-600">
              {item.message}
            </p>
            {item.mail_error && (
              <p className="mt-3 text-sm text-red-600">Lỗi email: {item.mail_error}</p>
            )}
          </div>

          {item.replies && item.replies.length > 0 && (
            <div className="mt-4 space-y-3">
              {item.replies.map((reply) => (
                <div key={reply.id} className="rounded-2xl border border-slate-100 p-4 text-sm">
                  <div className="flex items-center justify-between gap-3">
                    <p className="font-semibold text-slate-900">{reply.subject}</p>
                    <span
                      className={reply.mail_status === 'sent' ? 'text-emerald-600' : 'text-red-600'}
                    >
                      {reply.mail_status}
                    </span>
                  </div>
                  <p className="mt-2 whitespace-pre-line text-slate-600">{reply.message}</p>
                  <p className="mt-2 text-xs text-slate-400">{formatDateTime(reply.created_at)}</p>
                </div>
              ))}
            </div>
          )}

          {replyingId === item.id && (
            <form
              onSubmit={(event) => void sendReply(event, item.id)}
              className="mt-4 space-y-3 rounded-2xl border border-blue-100 bg-blue-50 p-4"
            >
              <Input
                label="Tiêu đề phản hồi"
                value={replyForm.subject}
                onChange={(event) => setReplyForm({ ...replyForm, subject: event.target.value })}
                required
              />
              <label className="block text-sm font-medium text-slate-700">
                Nội dung phản hồi
                <textarea
                  value={replyForm.message}
                  onChange={(event) => setReplyForm({ ...replyForm, message: event.target.value })}
                  rows={5}
                  className="mt-2 w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 outline-none focus:border-blue-500"
                  required
                />
              </label>
              <div className="flex flex-wrap gap-3">
                <Button type="submit" disabled={sending}>
                  <Send className="h-4 w-4" />
                  <span>{sending ? 'Đang gửi...' : 'Gửi email'}</span>
                </Button>
                <Button type="button" variant="secondary" onClick={() => setReplyingId(null)}>
                  Hủy
                </Button>
              </div>
            </form>
          )}
        </div>
      ))}
    </div>
  )
}
