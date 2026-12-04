/**
 * Errores de formulario del portal en palabras sencillas.
 *
 * El servidor todavía responde con los mensajes de validación por defecto, en
 * inglés («The name field is required.»). Mientras no existan las
 * traducciones del lado del servidor, aquí se convierten los más comunes; un
 * mensaje que ya viene en español se muestra tal cual.
 */
const rules: Array<[RegExp, (match: RegExpMatchArray) => string]> = [
    [/field is required/i, () => 'Falta este dato.'],
    [
        /must be a valid email address/i,
        () => 'Escribe un correo completo, como nombre@empresa.com.',
    ],
    [/has already been taken/i, () => 'Ya está en uso. Escribe otro.'],
    [
        /confirmation does not match|must match/i,
        () => 'No coincide con lo que escribiste arriba. Escríbelo igual.',
    ],
    [
        /must be at least (\d+) characters/i,
        (m) => `Es muy corto: usa al menos ${m[1]} caracteres.`,
    ],
    [
        /must not be greater than (\d+) characters/i,
        (m) => `Es muy largo: usa ${m[1]} caracteres como máximo.`,
    ],
    [/must be (\d+) characters/i, (m) => `Debe tener ${m[1]} caracteres.`],
    [
        /at least one uppercase and one lowercase/i,
        () => 'Combina letras mayúsculas y minúsculas.',
    ],
    [/at least one symbol/i, () => 'Agrega al menos un símbolo, como ! o #.'],
    [/at least one number/i, () => 'Agrega al menos un número.'],
    [/at least one letter/i, () => 'Agrega al menos una letra.'],
    [
        /appeared in a data leak/i,
        () => 'Esa contraseña es muy conocida y no es segura. Elige otra.',
    ],
    [
        /password (is|was) incorrect/i,
        () => 'Esa no es tu contraseña actual. Escríbela de nuevo.',
    ],
    [
        /two factor authentication code was invalid|provided code was invalid/i,
        () =>
            'Ese código no es correcto o ya venció. Escribe el que sale ahora.',
    ],
    [/selected .* is invalid/i, () => 'Elige una de las opciones.'],
    [/must be a number|must be an integer/i, () => 'Escribe solo números.'],
    [/must be at least (\d+)/i, (m) => `El mínimo es ${m[1]}.`],
    [/must not be greater than (\d+)/i, (m) => `El máximo es ${m[1]}.`],
    [/is not a valid date|must be a valid date/i, () => 'Elige una fecha.'],
];

/** Solo los mensajes por defecto empiezan así; lo demás ya está escrito para la persona. */
const looksDefault = /^The\s.+\.$/;

export function plainError(message?: string | null): string {
    const text = String(message ?? '').trim();
    if (!text) return '';

    for (const [pattern, write] of rules) {
        const match = text.match(pattern);
        if (match) return write(match);
    }

    return looksDefault.test(text) ? 'Revisa este dato.' : text;
}
