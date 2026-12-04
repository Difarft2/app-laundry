import { nextTick, onBeforeUnmount, ref } from 'vue'
import { Html5Qrcode, Html5QrcodeSupportedFormats } from 'html5-qrcode'
import { extractOrderCode } from '@/utils/order-qr'

/**
 * Scanner QR nota bersama. QR nota berisi Nomor Nota mentah (ORD-...), bukan
 * ID internal. Setelah kode valid terbaca, scanner berhenti agar tidak
 * memicu lookup berulang.
 */
export const useOrderQrScanner = (elementId: string, onCode: (code: string) => void) => {
  const isScanning = ref(false)
  const scannerError = ref('')

  let scanner: Html5Qrcode | null = null
  let hasResult = false

  const stop = async (): Promise<void> => {
    if (!scanner) return

    try {
      if (isScanning.value) {
        await scanner.stop()
      }
      await scanner.clear()
    } catch {
      // Kamera bisa sudah ditutup browser/dialog.
    } finally {
      scanner = null
      isScanning.value = false
    }
  }

  const start = async (): Promise<void> => {
    scannerError.value = ''
    hasResult = false

    await stop()
    await nextTick()

    try {
      scanner = new Html5Qrcode(elementId, {
        formatsToSupport: [Html5QrcodeSupportedFormats.QR_CODE],
        verbose: false,
      })

      await scanner.start(
        { facingMode: 'environment' },
        { fps: 10, qrbox: { width: 240, height: 240 } },
        (decodedText) => {
          if (hasResult) return

          const code = extractOrderCode(decodedText)
          if (!code) {
            scannerError.value =
              'QR Code tidak valid. Pastikan QR berasal dari nota Pemuda Laundry.'
            return
          }

          hasResult = true
          onCode(code)
          void stop()
        },
        () => {
          // Frame belum terbaca.
        },
      )

      isScanning.value = true
    } catch {
      scannerError.value =
        'Kamera tidak dapat dibuka. Pastikan izin kamera diberikan dan halaman diakses melalui HTTPS.'
      await stop()
    }
  }

  onBeforeUnmount(() => {
    void stop()
  })

  return { isScanning, scannerError, start, stop }
}
