/**
 * Tipos de comprobante fiscal dominicano. «31» o «B01» no dicen nada a quien
 * lee una factura: se muestra el nombre del comprobante.
 */
const DOCUMENT_TYPES: Record<string, string> = {
    '31': 'Factura de crédito fiscal',
    '32': 'Factura de consumo',
    '33': 'Nota de débito',
    '34': 'Nota de crédito',
    '41': 'Comprobante de compras',
    '43': 'Gastos menores',
    '44': 'Régimen especial',
    '45': 'Comprobante gubernamental',
    '46': 'Comprobante de exportación',
    '47': 'Pago al exterior',
    B01: 'Factura de crédito fiscal',
    B02: 'Factura de consumo',
    B03: 'Nota de débito',
    B04: 'Nota de crédito',
    B14: 'Régimen especial',
    B15: 'Comprobante gubernamental',
};

/** «31» → «Factura de crédito fiscal». Un código desconocido se devuelve tal cual. */
export function fiscalDocumentName(code: string | null | undefined): string {
    const key = String(code ?? '')
        .trim()
        .toUpperCase();

    return DOCUMENT_TYPES[key] ?? code ?? '';
}
