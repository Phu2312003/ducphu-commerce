import {
  ExternalLink,
  Facebook,
  Github,
  Instagram,
  Mail,
  MapPin,
  Phone,
  Youtube,
} from 'lucide-react'
import { Link } from 'react-router'
import { useSite } from '../../../contexts/SiteContext'
import { developerProfile, resolveDeveloperContact } from '../../data/developerProfile'

export function Footer() {
  const { bootstrap } = useSite()
  const settings = bootstrap?.settings
  const contact = resolveDeveloperContact(settings)

  return (
    <footer className="mt-16 bg-slate-950 text-slate-300">
      <div className="mx-auto grid max-w-7xl gap-10 px-4 py-12 md:grid-cols-4 md:px-6 lg:px-8">
        <div>
          <h3 className="mb-4 text-2xl font-bold text-white">
            {settings?.site_name || 'DucPhu Commerce'}
          </h3>
          <p className="text-sm leading-6 text-slate-400">
            {settings?.site_description ||
              'Website thương mại điện tử đa kênh, tối ưu trải nghiệm mua sắm trên mobile và desktop.'}
          </p>
        </div>

        <div>
          <h4 className="mb-4 text-sm font-semibold uppercase tracking-[0.2em] text-white">
            Khám phá
          </h4>
          <div className="grid gap-2 text-sm">
            <Link to="/" className="hover:text-white">
              Trang chủ
            </Link>
            <Link to="/about" className="hover:text-white">
              Giới thiệu
            </Link>
            <Link to="/products" className="hover:text-white">
              Danh mục sản phẩm
            </Link>
            <Link to="/news" className="hover:text-white">
              Tin tức
            </Link>
            <Link to="/contact" className="hover:text-white">
              Liên hệ
            </Link>
          </div>
        </div>

        <div>
          <h4 className="mb-4 text-sm font-semibold uppercase tracking-[0.2em] text-white">
            Chính sách
          </h4>
          <div className="grid gap-2 text-sm text-slate-400">
            <p>Đổi trả 7 ngày cho sản phẩm lỗi kỹ thuật.</p>
            <p>Bảo hành chính hãng theo từng thương hiệu.</p>
            <p>Hỗ trợ giao hàng toàn quốc và giao nhanh nội thành.</p>
          </div>
        </div>

        <div>
          <h4 className="mb-4 text-sm font-semibold uppercase tracking-[0.2em] text-white">
            Tác giả dự án
          </h4>
          <p className="font-semibold text-white">{developerProfile.name}</p>
          <p className="mt-1 text-sm text-blue-300">{developerProfile.title}</p>
          <div className="grid gap-3 text-sm">
            <a
              href={contact.phone.href}
              className="mt-3 flex items-center gap-2 transition hover:text-white"
            >
              <Phone className="h-4 w-4" />
              {contact.phone.display}
            </a>
            <a
              href={`mailto:${contact.email}`}
              className="flex items-center gap-2 transition hover:text-white"
            >
              <Mail className="h-4 w-4" />
              {contact.email}
            </a>
            <p className="flex items-start gap-2">
              <MapPin className="mt-0.5 h-4 w-4" />
              <span>{contact.location}</span>
            </p>
          </div>

          <div className="mt-4 flex items-center gap-4 text-white">
            <a
              href={developerProfile.githubUrl}
              target="_blank"
              rel="noreferrer"
              aria-label={`GitHub của ${developerProfile.name}`}
              title="GitHub"
              className="transition hover:-translate-y-0.5 hover:text-blue-300"
            >
              <Github className="h-5 w-5" />
            </a>
            <a
              href={developerProfile.portfolioUrl}
              target="_blank"
              rel="noreferrer"
              aria-label={`Portfolio của ${developerProfile.name}`}
              title="Portfolio"
              className="transition hover:-translate-y-0.5 hover:text-blue-300"
            >
              <ExternalLink className="h-5 w-5" />
            </a>
            {settings?.facebook_url && (
              <a
                href={settings.facebook_url}
                target="_blank"
                rel="noreferrer"
                aria-label="Facebook"
              >
                <Facebook className="h-5 w-5" />
              </a>
            )}
            {settings?.instagram_url && (
              <a
                href={settings.instagram_url}
                target="_blank"
                rel="noreferrer"
                aria-label="Instagram"
              >
                <Instagram className="h-5 w-5" />
              </a>
            )}
            {settings?.youtube_url && (
              <a href={settings.youtube_url} target="_blank" rel="noreferrer" aria-label="YouTube">
                <Youtube className="h-5 w-5" />
              </a>
            )}
          </div>
        </div>
      </div>

      <div className="border-t border-slate-800 py-4 text-center text-sm text-slate-500">
        © {new Date().getFullYear()} {settings?.site_name || 'DucPhu Commerce'} · Phát triển bởi{' '}
        {developerProfile.name}.
      </div>
    </footer>
  )
}
