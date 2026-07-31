import {
  BriefcaseBusiness,
  Code2,
  ExternalLink,
  Github,
  GraduationCap,
  Mail,
  MapPin,
  Phone,
} from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { useSite } from '../../../contexts/SiteContext'
import type { PageContent } from '../../../types'
import { developerProfile, resolveDeveloperContact } from '../../data/developerProfile'
import { PageLoader } from '../../components/shared/PageLoader'
import { storefrontService } from '../../services/storefront'
import { getErrorMessage } from '../../utils/error'

export function AboutPage() {
  const { bootstrap } = useSite()
  const contact = resolveDeveloperContact(bootstrap?.settings)
  const [page, setPage] = useState<PageContent | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => {
    const load = async () => {
      try {
        const response = await storefrontService.page('about')
        setPage(response.page)
      } catch (err) {
        setError(getErrorMessage(err, 'Không thể tải phần giới thiệu dự án.'))
      } finally {
        setLoading(false)
      }
    }
    void load()
  }, [])

  if (loading) return <PageLoader />

  return (
    <div className="space-y-10">
      {error && (
        <div role="alert" className="rounded-2xl bg-amber-50 p-4 text-sm text-amber-800">
          {error} Hồ sơ tác giả vẫn được hiển thị từ source của dự án.
        </div>
      )}

      <section className="relative overflow-hidden rounded-[2rem] bg-slate-950 px-7 py-12 text-white shadow-xl md:px-12 md:py-16">
        <div aria-hidden="true" className="absolute inset-y-0 right-0 w-1/3 bg-blue-600/10" />
        <div className="relative max-w-4xl">
          <p className="text-xs font-semibold uppercase tracking-[0.32em] text-blue-300">
            Người phát triển DucPhu Commerce
          </p>
          <h1 className="mt-5 text-4xl font-black tracking-tight md:text-6xl">
            {developerProfile.name}
          </h1>
          <p className="mt-3 text-xl font-semibold text-blue-300">{developerProfile.title}</p>
          <p className="mt-7 max-w-3xl text-base leading-8 text-slate-300 md:text-lg">
            {developerProfile.summary} {developerProfile.introduction}
          </p>

          <div className="mt-8 flex flex-wrap gap-3">
            <a
              href={developerProfile.githubUrl}
              target="_blank"
              rel="noreferrer"
              className="inline-flex items-center gap-2 rounded-2xl bg-blue-600 px-5 py-3 text-sm font-semibold text-white transition hover:-translate-y-0.5 hover:bg-blue-500"
            >
              <Github className="h-4 w-4" /> GitHub
            </a>
            <a
              href={developerProfile.portfolioUrl}
              target="_blank"
              rel="noreferrer"
              className="inline-flex items-center gap-2 rounded-2xl border border-slate-700 px-5 py-3 text-sm font-semibold text-slate-100 transition hover:-translate-y-0.5 hover:border-slate-500 hover:bg-slate-900"
            >
              Portfolio <ExternalLink className="h-4 w-4" />
            </a>
            <Link
              to="/contact"
              className="inline-flex items-center gap-2 rounded-2xl border border-slate-700 px-5 py-3 text-sm font-semibold text-slate-100 transition hover:-translate-y-0.5 hover:border-slate-500 hover:bg-slate-900"
            >
              <Mail className="h-4 w-4" /> Liên hệ
            </Link>
          </div>

          <div className="mt-9 flex flex-wrap gap-x-6 gap-y-3 border-t border-white/10 pt-6 text-sm text-slate-300">
            <a href={contact.phone.href} className="flex items-center gap-2 hover:text-white">
              <Phone className="h-4 w-4 text-blue-300" /> {contact.phone.display}
            </a>
            <a
              href={`mailto:${contact.email}`}
              className="flex items-center gap-2 hover:text-white"
            >
              <Mail className="h-4 w-4 text-blue-300" /> {contact.email}
            </a>
            <span className="flex items-center gap-2">
              <MapPin className="h-4 w-4 text-blue-300" /> {contact.location}
            </span>
          </div>
        </div>
      </section>

      <section className="grid gap-10 lg:grid-cols-[minmax(0,1.35fr)_minmax(280px,0.65fr)]">
        <div>
          <div className="flex items-center gap-3">
            <BriefcaseBusiness className="h-5 w-5 text-blue-600" />
            <h2 className="text-2xl font-bold text-slate-900">Kinh nghiệm làm việc</h2>
          </div>
          <div className="mt-6 border-l-2 border-blue-200 pl-6">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
              <div>
                <h3 className="text-lg font-bold text-slate-900">
                  {developerProfile.experience.company}
                </h3>
                <p className="mt-1 font-semibold text-blue-600">
                  {developerProfile.experience.role}
                </p>
              </div>
              <p className="text-sm font-medium text-slate-500">
                {developerProfile.experience.period}
              </p>
            </div>
            <ul className="mt-5 grid gap-3 text-sm leading-6 text-slate-600">
              {developerProfile.experience.highlights.map((highlight) => (
                <li key={highlight} className="flex gap-3">
                  <span
                    aria-hidden="true"
                    className="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-blue-500"
                  />
                  <span>{highlight}</span>
                </li>
              ))}
            </ul>
          </div>
        </div>

        <div className="border-t border-slate-200 pt-7 lg:border-l lg:border-t-0 lg:pl-9 lg:pt-0">
          <div className="flex items-center gap-3">
            <GraduationCap className="h-5 w-5 text-blue-600" />
            <h2 className="text-2xl font-bold text-slate-900">Học vấn</h2>
          </div>
          <h3 className="mt-6 font-bold leading-6 text-slate-900">
            {developerProfile.education.school}
          </h3>
          <p className="mt-2 text-sm leading-6 text-slate-600">
            {developerProfile.education.program}
          </p>
          <p className="mt-4 text-sm font-medium text-slate-500">
            {developerProfile.education.period}
          </p>
          <p className="mt-1 text-sm text-slate-600">{developerProfile.education.classification}</p>
          <p className="mt-5 border-t border-slate-200 pt-5 text-sm text-slate-600">
            {developerProfile.language}
          </p>
        </div>
      </section>

      <section className="border-y border-slate-200 py-10">
        <div className="flex items-center gap-3">
          <Code2 className="h-5 w-5 text-blue-600" />
          <h2 className="text-2xl font-bold text-slate-900">Kỹ năng chuyên môn</h2>
        </div>
        <div className="mt-7 divide-y divide-slate-200">
          {developerProfile.skillGroups.map((group) => (
            <div key={group.label} className="grid gap-2 py-4 md:grid-cols-[180px_1fr]">
              <h3 className="font-bold text-slate-900">{group.label}</h3>
              <p className="text-sm leading-6 text-slate-600">{group.skills.join(' · ')}</p>
            </div>
          ))}
        </div>
      </section>

      <section
        className={`overflow-hidden rounded-[2rem] bg-white shadow-sm ${page?.banner_url ? 'lg:grid lg:grid-cols-[0.9fr_1.1fr]' : ''}`}
      >
        {page?.banner_url && (
          <img
            src={page.banner_url}
            alt={page.title || 'DucPhu Commerce'}
            className="h-72 w-full object-cover lg:h-full"
          />
        )}
        <div className="p-8 md:p-10">
          <p className="text-xs font-semibold uppercase tracking-[0.28em] text-blue-600">
            Dự án tiêu biểu
          </p>
          <h2 className="mt-3 text-3xl font-black text-slate-900">
            {page?.title || 'DucPhu Commerce — Full-Stack E-Commerce Platform'}
          </h2>
          <p className="mt-4 text-base leading-7 text-slate-600">
            {page?.summary ||
              'Dự án cá nhân thể hiện quy trình xây dựng, kiểm thử và triển khai một nền tảng thương mại điện tử hoàn chỉnh.'}
          </p>
          {page?.content && (
            <p className="mt-5 whitespace-pre-line text-sm leading-7 text-slate-600">
              {page.content}
            </p>
          )}
          <ul className="mt-6 grid gap-3 text-sm text-slate-700">
            {developerProfile.projectProof.map((item) => (
              <li key={item} className="flex gap-3">
                <span
                  aria-hidden="true"
                  className="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-blue-500"
                />
                <span>{item}</span>
              </li>
            ))}
          </ul>
          <a
            href="https://github.com/Phu2312003/ducphu-commerce"
            target="_blank"
            rel="noreferrer"
            className="mt-7 inline-flex items-center gap-2 text-sm font-semibold text-blue-600 hover:underline"
          >
            Xem source code <ExternalLink className="h-4 w-4" />
          </a>
        </div>
      </section>
    </div>
  )
}
