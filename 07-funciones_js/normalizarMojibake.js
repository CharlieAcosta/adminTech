/**
 * normalizarMojibake - Revierte, solo para su visualización/comparación, textos UTF-8 que fueron
 * re-codificados al escribirse por una conexión MySQL "latin1" (doble o triple codificación).
 *
 * Ejemplo (datos reales de obras_asistencia.obas_dispositivo):
 *   'MiÃ±o'    (4D69C383C2B16F)          -> 'Miño'   (doble codificación)
 *   'MiÃƒÂ±o' (4D69C383C692C382C2B16F)  -> 'Miño'   (triple codificación)
 *
 * Cada capa se revierte así: texto -> bytes según el "latin1" de MySQL (que en realidad es
 * Windows-1252, con 0x81, 0x8D, 0x8F, 0x90 y 0x9D mapeados a U+0081, U+008D, U+008F, U+0090
 * y U+009D) -> decodificación UTF-8 ESTRICTA. Una capa solo se revierte si:
 *   - todos los caracteres son representables en ese latin1,
 *   - hay al menos un byte no ASCII,
 *   - los bytes forman UTF-8 válido y el resultado es distinto del texto.
 *
 * Garantías:
 *   - Los textos ASCII y los textos UTF-8 correctos (p. ej. 'Miño') se devuelven sin cambios.
 *   - No reemplaza ni elimina caracteres: si una capa no es reversible de forma exacta, se detiene.
 *   - Máximo MAX_CAPAS reversiones; si después todavía quedaría otra capa reversible, la
 *     profundidad no es reconocida y se devuelve el valor ORIGINAL (idempotente).
 *   - No depende de ningún otro valor (p. ej. el apellido esperado).
 *   - Valores que no son string (null, undefined, números) y '' se devuelven tal cual.
 *
 * @param {*} valor - Texto a normalizar.
 * @returns {*} El texto normalizado, o el valor original si no corresponde normalizar.
 */
(function (global) {
    'use strict';

    // Code points de Windows-1252 para los bytes 0x80-0x9F (los 5 indefinidos, como en MySQL latin1)
    const CP1252_80_9F = [
        0x20AC, 0x0081, 0x201A, 0x0192, 0x201E, 0x2026, 0x2020, 0x2021,
        0x02C6, 0x2030, 0x0160, 0x2039, 0x0152, 0x008D, 0x017D, 0x008F,
        0x0090, 0x2018, 0x2019, 0x201C, 0x201D, 0x2022, 0x2013, 0x2014,
        0x02DC, 0x2122, 0x0161, 0x203A, 0x0153, 0x009D, 0x017E, 0x0178
    ];

    // Code point -> byte del latin1 de MySQL
    const CODEPOINT_A_BYTE = new Map();
    for (let b = 0; b < 256; b++) {
        CODEPOINT_A_BYTE.set(b >= 0x80 && b <= 0x9F ? CP1252_80_9F[b - 0x80] : b, b);
    }

    const MAX_CAPAS = 3;
    const decodificadorEstricto = new TextDecoder('utf-8', { fatal: true });

    // Revierte una capa de codificación; devuelve null si no es reversible de forma exacta.
    function revertirUnaCapa(texto) {
        const bytes = new Uint8Array(texto.length);
        let tieneNoAscii = false;

        for (let i = 0; i < texto.length; i++) {
            const byte = CODEPOINT_A_BYTE.get(texto.charCodeAt(i));
            if (byte === undefined) return null; // carácter fuera del latin1 de MySQL
            if (byte >= 0x80) tieneNoAscii = true;
            bytes[i] = byte;
        }

        if (!tieneNoAscii) return null;

        try {
            const resultado = decodificadorEstricto.decode(bytes);
            return resultado !== texto ? resultado : null;
        } catch (e) {
            return null; // los bytes no forman UTF-8 válido: no es una capa de doble codificación
        }
    }

    function normalizarMojibake(valor) {
        if (typeof valor !== 'string' || valor === '') return valor;

        let actual = valor;
        for (let capa = 0; capa < MAX_CAPAS; capa++) {
            const siguiente = revertirUnaCapa(actual);
            if (siguiente === null) return actual;
            actual = siguiente;
        }

        // Todavía reversible después de MAX_CAPAS: profundidad no reconocida, se preserva el original
        return revertirUnaCapa(actual) === null ? actual : valor;
    }

    global.normalizarMojibake = normalizarMojibake;
})(typeof window !== 'undefined' ? window : globalThis);
