import { fireEvent, render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { useState } from 'react'
import { describe, expect, it } from 'vitest'
import { Modal } from './Modal'

function ModalHarness() {
  const [isOpen, setIsOpen] = useState(false)

  return (
    <>
      <button type="button" onClick={() => setIsOpen(true)}>
        Mở chỉnh sửa
      </button>
      <Modal isOpen={isOpen} onClose={() => setIsOpen(false)} title="Chỉnh sửa sản phẩm">
        <button type="button">Lưu thay đổi</button>
      </Modal>
    </>
  )
}

describe('Modal accessibility', () => {
  it('labels the dialog, traps focus, closes with Escape and restores focus', async () => {
    const user = userEvent.setup()
    render(<ModalHarness />)
    const trigger = screen.getByRole('button', { name: 'Mở chỉnh sửa' })

    await user.click(trigger)

    const dialog = screen.getByRole('dialog', { name: 'Chỉnh sửa sản phẩm' })
    const closeButton = within(dialog).getByRole('button', { name: 'Đóng hộp thoại' })
    const saveButton = within(dialog).getByRole('button', { name: 'Lưu thay đổi' })
    expect(dialog).toHaveAttribute('aria-modal', 'true')
    expect(closeButton).toHaveFocus()

    fireEvent.keyDown(document, { key: 'Tab', shiftKey: true })
    expect(saveButton).toHaveFocus()
    fireEvent.keyDown(document, { key: 'Tab' })
    expect(closeButton).toHaveFocus()

    await user.keyboard('{Escape}')

    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    expect(trigger).toHaveFocus()
  })
})
