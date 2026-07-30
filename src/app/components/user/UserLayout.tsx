import type { ReactNode } from 'react'
import { Header } from './Header'
import { Footer } from './Footer'

export function UserLayout({ children }: { children: ReactNode }) {
  return (
    <div className="min-h-screen bg-slate-50 text-slate-900">
      <Header />
      <main className="mx-auto min-h-[60vh] w-full max-w-7xl px-4 py-8 md:px-6 lg:px-8">
        {children}
      </main>
      <Footer />
    </div>
  )
}
