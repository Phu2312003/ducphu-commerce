export const developerProfile = {
  name: 'Lương Đức Phú',
  title: 'Full-Stack Developer',
  phone: {
    display: '+84 917 829 075',
    href: 'tel:+84917829075',
  },
  email: 'luongducphucv@gmail.com',
  location: 'Bến Cát, Bình Dương',
  portfolioUrl: 'https://ducphu-cv-main.vercel.app/',
  githubUrl: 'https://github.com/Phu2312003',
  summary:
    'Lập trình viên Full-stack có kinh nghiệm phát triển giao diện thực tế và trực tiếp xây dựng, triển khai ứng dụng với React, TypeScript, PHP và MySQL.',
  introduction:
    'Tôi tập trung vào giao diện responsive, tích hợp REST API và các quy trình thương mại điện tử có xác thực JWT, phân quyền, thanh toán PayOS, kiểm thử tự động và hệ thống quản trị.',
  experience: {
    company: 'Quoc Bao Software Company Limited',
    role: 'Front-End Developer',
    period: '09/2024 – 04/2025',
    highlights: [
      'Phát triển và duy trì giao diện responsive cho desktop và thiết bị di động.',
      'Chuyển thiết kế Figma thành giao diện web và tích hợp REST API.',
      'Xử lý trạng thái tải, kiểm tra dữ liệu, lỗi giao diện và tối ưu SEO cơ bản.',
      'Phối hợp phát triển, kiểm thử và quản lý mã nguồn bằng Git.',
    ],
  },
  education: {
    school: 'University of Foreign Languages and Information Technology',
    program: 'Information Technology — Web and Mobile Application Development',
    period: '09/2021 – Hiện tại',
    classification: 'Xếp loại học tập: Khá',
  },
  language: 'Tiếng Anh cơ bản',
  skillGroups: [
    {
      label: 'Frontend',
      skills: [
        'React',
        'TypeScript',
        'JavaScript ES6+',
        'HTML5',
        'CSS3',
        'Tailwind CSS',
        'React Router',
        'Vite',
      ],
    },
    {
      label: 'Backend',
      skills: ['PHP', 'Node.js', 'Express.js', 'REST API', 'JWT', 'RBAC'],
    },
    {
      label: 'Database',
      skills: ['MySQL', 'PDO', 'Database Design', 'Foreign Keys', 'Transactions'],
    },
    {
      label: 'Testing & Delivery',
      skills: ['Vitest', 'Playwright', 'PHP Testing', 'GitHub Actions', 'Git', 'Postman', 'cPanel'],
    },
  ],
  projectProof: [
    'React và TypeScript cho storefront và Admin CMS',
    'PHP REST API theo kiến trúc Controller–Service–Repository',
    'MySQL với transaction, row locking và kiểm tra toàn vẹn dữ liệu',
    'PayOS webhook, idempotency, reconciliation và CI tự động',
  ],
} as const

interface ContactSettings {
  contact_phone?: string
  contact_email?: string
  contact_address?: string
}

export function resolveDeveloperContact(settings?: ContactSettings) {
  const phoneDisplay = settings?.contact_phone?.trim() || developerProfile.phone.display
  const normalizedPhone = phoneDisplay.replace(/[^\d+]/g, '')

  return {
    phone: {
      display: phoneDisplay,
      href: normalizedPhone ? `tel:${normalizedPhone}` : developerProfile.phone.href,
    },
    email: settings?.contact_email?.trim() || developerProfile.email,
    location: settings?.contact_address?.trim() || developerProfile.location,
  }
}
