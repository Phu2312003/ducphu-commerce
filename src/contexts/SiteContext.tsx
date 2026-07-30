import { createContext, ReactNode, useContext, useEffect, useState } from 'react'
import type { BootstrapData } from '../types'
import { storefrontService } from '../app/services/storefront'
import { subscribeBootstrapUpdated } from '../app/utils/events'

interface SiteContextType {
  bootstrap: BootstrapData | null
  loading: boolean
  error: string
  refresh: () => Promise<void>
}

const SiteContext = createContext<SiteContextType | undefined>(undefined)

export function SiteProvider({ children }: { children: ReactNode }) {
  const [bootstrap, setBootstrap] = useState<BootstrapData | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  const load = async () => {
    try {
      setError('')
      const data = await storefrontService.bootstrap()
      setBootstrap(data)
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Không thể tải dữ liệu website.')
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    void load()
    return subscribeBootstrapUpdated(() => {
      void load()
    })
  }, [])

  return (
    <SiteContext.Provider value={{ bootstrap, loading, error, refresh: load }}>
      {children}
    </SiteContext.Provider>
  )
}

export function useSite() {
  const context = useContext(SiteContext)
  if (!context) {
    throw new Error('useSite must be used within a SiteProvider')
  }
  return context
}
