'use client'

import { useEffect, useRef } from 'react'
import JSZip from 'jszip'

declare global {
  interface Window { JsBarcode?: any }
}

const SCRIPT_URL = 'https://unpkg.com/jsbarcode@3.11.6/dist/JsBarcode.all.min.js'
let scriptLoadPromise: Promise<void> | null = null

type BarcodeProduct = { barcode: string; productId: string; name: string; type?: string; category?: string; section?: string }

const typeLabels: Record<string, string> = {
  tayyor: 'Tayyor mahsulot',
  xom: 'Xom ashyo',
  yarim_tayyor: 'Yarim tayyor mahsulot',
}

function safeFilePart(value: string) {
  return value.trim().replace(/[<>:"/\\|?*\x00-\x1F]/g, '-').replace(/\s+/g, ' ').replace(/[. ]+$/, '') || 'Nomsiz'
}

function barcodeFileName(product: BarcodeProduct) {
  return `${safeFilePart(product.name)} - ${product.barcode}.png`
}

async function createBarcodeLabel(product: BarcodeProduct) {
  const barcodeCanvas = document.createElement('canvas')
  window.JsBarcode(barcodeCanvas, product.barcode, { format: 'CODE128', width: 3, height: 70, displayValue: true, fontSize: 18, margin: 10 })

  const typeLabel = product.type ? (typeLabels[product.type] ?? product.type) : null
  const headerHeight = typeLabel ? 54 : 34
  const composed = document.createElement('canvas')
  composed.width = Math.max(barcodeCanvas.width, 260)
  composed.height = barcodeCanvas.height + headerHeight

  const ctx = composed.getContext('2d')
  if (!ctx) throw new Error('Barcode rasm konteyneri yaratilmadi.')
  ctx.fillStyle = '#ffffff'
  ctx.fillRect(0, 0, composed.width, composed.height)
  ctx.fillStyle = '#000000'
  ctx.textAlign = 'center'
  if (typeLabel) {
    ctx.font = '12px sans-serif'
    ctx.fillText(typeLabel, composed.width / 2, 18)
    ctx.font = 'bold 15px sans-serif'
    ctx.fillText(`ID: ${product.productId}  •  ${product.name}`, composed.width / 2, 38)
  } else {
    ctx.font = 'bold 15px sans-serif'
    ctx.fillText(`ID: ${product.productId}  •  ${product.name}`, composed.width / 2, 22)
  }
  ctx.drawImage(barcodeCanvas, (composed.width - barcodeCanvas.width) / 2, headerHeight)
  return composed
}

function loadJsBarcode(): Promise<void> {
  if (window.JsBarcode) return Promise.resolve()
  if (scriptLoadPromise) return scriptLoadPromise
  scriptLoadPromise = new Promise((resolve, reject) => {
    const script = document.createElement('script')
    script.src = SCRIPT_URL
    script.onload = () => resolve()
    script.onerror = () => reject(new Error('Shtrix kod kutubxonasini yuklab bo‘lmadi.'))
    document.body.appendChild(script)
  })
  return scriptLoadPromise
}

// Berilgan kod uchun bosib chiqarish mumkin bo'lgan shtrix kod (Code128) chizadi
export function BarcodeImage({ value, className = '' }: { value: string; className?: string }) {
  const svgRef = useRef<SVGSVGElement>(null)

  useEffect(() => {
    let cancelled = false
    loadJsBarcode().then(() => {
      if (cancelled || !svgRef.current) return
      try {
        window.JsBarcode(svgRef.current, value, { format: 'CODE128', width: 2, height: 50, displayValue: true, fontSize: 14, margin: 6 })
      } catch { /* noto'g'ri qiymat bo'lsa jim o'tkazamiz */ }
    }).catch(() => {})
    return () => { cancelled = true }
  }, [value])

  return <svg ref={svgRef} className={className} />
}

// Shtrix kod + mahsulot ID, turi va nomini bitta PNG rasm qilib, kompyuterga yuklab beradi
export async function downloadBarcodeLabel(product: { barcode: string; productId: string; name: string; type?: string }) {
  if (!product.barcode) return
  await loadJsBarcode()
  const composed = await createBarcodeLabel(product)

  const url = composed.toDataURL('image/png')
  const link = document.createElement('a')
  link.href = url
  link.download = barcodeFileName(product)
  document.body.appendChild(link)
  link.click()
  document.body.removeChild(link)
}

export async function downloadAllBarcodeLabels(products: BarcodeProduct[]) {
  const barcodeProducts = products.filter((product) => product.barcode)
  if (barcodeProducts.length === 0) return false
  await loadJsBarcode()

  const zip = new JSZip()
  for (const product of barcodeProducts) {
    const folder = [
      typeLabels[product.type || 'tayyor'] || product.type || 'Mahsulotlar',
      product.section || 'Bo‘limsiz',
      product.category || 'Kategoriyasiz',
    ].map(safeFilePart).join('/')
    const canvas = await createBarcodeLabel(product)
    const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/png'))
    if (blob) zip.file(`${folder}/${barcodeFileName(product)}`, blob)
  }

  const archive = await zip.generateAsync({ type: 'blob' })
  const url = URL.createObjectURL(archive)
  const link = document.createElement('a')
  link.href = url
  link.download = `PW-OMBOR-shtrix-kodlar-${new Date().toISOString().slice(0, 10)}.zip`
  document.body.appendChild(link)
  link.click()
  document.body.removeChild(link)
  URL.revokeObjectURL(url)
  return true
}
