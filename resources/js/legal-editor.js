import 'trix';
import 'trix/dist/trix.css';

// A Trix alapértelmezett toolbar-ja tartalmaz egy fájl-csatolás gombot,
// amihez nincs feltöltési backend - a trix-file-accept blokkolása a
// toolbar-gombon kívül drag&drop-ra és beillesztésre is védekezik (a
// gomb elrejtése önmagában csak a gombot tüntetné el, ezekre nem védene).
document.addEventListener('trix-file-accept', (event) => {
    event.preventDefault();
});
