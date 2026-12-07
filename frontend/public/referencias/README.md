# Fotos de referencia de enfermedades

Se muestran en la validación de diagnósticos («Compara con fotos de referencia») y en las tarjetas
de Enfermedades. Se asocian por el código de la enfermedad en
`frontend/src/config/referenciasEnfermedades.js`; **no** se guardan en la base de datos
(la columna `enfermedades.imagen_referencia` no se modifica).

| Archivo | Clase de la CNN | Código | Foto original |
|---|---|---|---|
| `tizon-temprano.jpg` | early_blight | CNN-TTP | `earlyblt/earlyblt8003.jpg` |
| `tizon-tardio.jpg` | late_blight | CNN-TT | `lateblt/lateblt12486.jpg` |
| `sana.jpg` | healthy | CNN-SANA | `healthy/healthy6177.jpg` |

Las tres fotos son del conjunto de **entrenamiento** de la CNN (ver `cnn_service/training_v2/README.md`),
reducidas a 480 px de lado mayor, sin otros cambios.

## Fuente y licencia

- **Conjunto:** *Irish Potato Imagery Dataset for Early Detection of Crop Diseases* (Tanzania), versión 01, publicado el 26 de agosto de 2023.
- **Autores:** Hudson Laizer, Neema Mduma, Dina Machuve, Tumaini Lyimo, Claire Babirye, Jenifa Swai y Adam Siwingwa.
- **Repositorio:** Zenodo, DOI [10.5281/zenodo.8286529](https://doi.org/10.5281/zenodo.8286529).
- **Licencia:** Creative Commons Attribution 4.0 International ([CC BY 4.0](https://creativecommons.org/licenses/by/4.0/)). Permite copiar, redistribuir y adaptar con atribución. Licencia verificada en la página del registro el 6 de diciembre de 2026.

Atribución sugerida: «Fotos: Laizer et al. (2023), Irish Potato Imagery Dataset, Zenodo, CC BY 4.0».

Las otras 19 enfermedades del catálogo no tienen foto de referencia: se muestran con un ícono.
