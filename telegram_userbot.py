#!/usr/bin/env python3
# -*- coding: utf-8 -*-
from __future__ import annotations
import os, re, asyncio, logging
from dataclasses import dataclass
from datetime import datetime, timezone
from typing import Dict, Set, List, Optional
from telethon import TelegramClient, events
from telethon.tl.types import MessageMediaPhoto

# ================= CONFIG =================
API_ID = 36085952
API_HASH = "62624bc85914e366bc0a6d1b0c9c158f"
MONITORED_CHANNELS = ["-1002466728530"]
OUTPUT_FILE = "links.txt"
OUTPUT_FILE_ALL = "links2.txt"
IMAGES_DIR = "images"
ACCEPTED_FILE = "accepted.txt"
REJECTED_FILE = "rejected.txt"
DUPLICATES_FILE = "duplicates.txt"
SUPPORTED_DOMAINS = ["mega.nz", "mediafire.com", "drive.google.com", "dropbox.com"]
URL_RE = re.compile(r"https?://[^\s<>'\"(){}\[\]]+", re.I)
BASE_DIR = os.path.dirname(os.path.abspath(__file__))
SESSION_PATH = os.path.join(BASE_DIR, "userbot_session")

logging.basicConfig(
    format="[%(asctime)s] %(levelname)s: %(message)s",
    datefmt="%Y-%m-%d %H:%M:%S",
    level=logging.INFO
)
log = logging.getLogger("bot")

# ================= MODEL =================
@dataclass
class Entry:
    channel: str
    date: datetime
    name: str
    url: str
    image: str
    message_id: int
    raw_text: str

@dataclass
class AllEntry:
    """Wpis dla links2.txt - WSZYSTKIE wiadomości"""
    channel: str
    date: datetime
    name: str
    url: str
    image: str
    message_id: int
    raw_text: str

# Zbiory dla istniejących wpisów (załadowane z plików)
existing_urls: Set[str] = set()  # URLe już w links.txt
existing_names: Set[str] = set()  # Nazwy już w links.txt
existing_file_ids: Set[str] = set()  # File IDs już w links.txt
existing_all_urls: Set[str] = set()  # URLe już w links2.txt

# Zbiory dla accepted/rejected
accepted_urls: Set[str] = set()
rejected_urls: Set[str] = set()

# Nowe znalezione wpisy do dodania
new_entries: List[Entry] = []
new_entries_all: List[AllEntry] = []

history_loaded = False

# ================= HELPERS =================
def normalize_name(s: str) -> str:
    """Normalizuje nazwę do porównywania (małe litery, bez wielokrotnych spacji)"""
    return re.sub(r"\s+", " ", s.strip().lower())

def normalize_url(url: str) -> str:
    """Normalizuje URL do porównywania (usuwa parametry, końcowe slashe)"""
    url = url.lower().strip()
    url = re.sub(r'^https?://', '', url)
    url = re.sub(r'^www\.', '', url)
    url = url.rstrip('/')
    if 'mega.nz' not in url:
        url = url.split('?')[0]
    return url

def extract_url_id(url: str) -> Optional[str]:
    """Wyciąga ID pliku z URL (dla mega, drive, itp)"""
    mega_match = re.search(r'mega\.nz/(?:file|folder)/([^/#?]+)', url)
    if mega_match:
        return f"mega:{mega_match.group(1)}"
    
    gdrive_match = re.search(r'(?:drive\.google\.com/.*?[/=]|id=)([a-zA-Z0-9_-]{25,})', url)
    if gdrive_match:
        return f"gdrive:{gdrive_match.group(1)}"
    
    dropbox_match = re.search(r'dropbox\.com/.*?/([^/?#]+)', url)
    if dropbox_match:
        return f"dropbox:{dropbox_match.group(1)}"
    
    mediafire_match = re.search(r'mediafire\.com/.*?/([^/?#]+)', url)
    if mediafire_match:
        return f"mediafire:{mediafire_match.group(1)}"
    
    return None

def extract_name_fingerprint(s: str) -> str:
    """Tworzy 'odcisk palca' nazwy - usuwa znaki specjalne, cyfry na końcu itp."""
    s = normalize_name(s)
    s = re.sub(r'\b(v\d+(\.\d+)*|20\d{2}|update|fix|patch|repack|proper|multi\d*|dlc)\b', '', s)
    s = re.sub(r'[\(\[\{].*?[\)\]\}]', '', s)
    s = re.sub(r'[^\w\s]', ' ', s)
    s = re.sub(r'\b\d+\b', '', s)
    s = re.sub(r'\b(complete|edition|goty|gold|ultimate|deluxe|remastered|definitive|enhanced|digital|full|final)\b', '', s, flags=re.I)
    return re.sub(r'\s+', ' ', s).strip()

def calculate_similarity(s1: str, s2: str) -> float:
    """Oblicza podobieństwo Jaccarda dla słów"""
    words1 = set(s1.lower().split())
    words2 = set(s2.lower().split())
    
    if not words1 or not words2:
        return 0.0
    
    intersection = len(words1 & words2)
    union = len(words1 | words2)
    
    return intersection / union if union > 0 else 0.0

def calculate_substring_similarity(s1: str, s2: str) -> float:
    """Sprawdza czy jeden string zawiera się w drugim (dla długich nazw)"""
    s1 = s1.lower().strip()
    s2 = s2.lower().strip()
    
    shorter = s1 if len(s1) < len(s2) else s2
    longer = s2 if len(s1) < len(s2) else s1
    
    if len(shorter) < 5:
        return 0.0
    
    if shorter in longer and len(shorter) / len(longer) > 0.7:
        return 0.95
    
    return 0.0

def is_similar_name(name1: str, name2: str, threshold: float = 0.75) -> bool:
    """Sprawdza czy nazwy są podobne - używa wielu metod"""
    fp1 = extract_name_fingerprint(name1)
    fp2 = extract_name_fingerprint(name2)
    
    if fp1 == fp2 and len(fp1) > 3:
        return True
    
    jaccard = calculate_similarity(fp1, fp2)
    if jaccard >= threshold:
        return True
    
    substring_sim = calculate_substring_similarity(name1, name2)
    if substring_sim > 0.9:
        return True
    
    if len(fp1.split()) <= 3 and len(fp2.split()) <= 3:
        if jaccard >= 0.65:
            return True
    
    return False

def extract_urls(text: str) -> List[str]:
    """Wyciąga wszystkie URL z tekstu"""
    urls = URL_RE.findall(text or "")
    return [u for u in urls if any(d in u.lower() for d in SUPPORTED_DOMAINS)]

def extract_name(text: str) -> str:
    """Wyciąga nazwę z tekstu wiadomości"""
    if not text:
        return "Unknown"
    
    lines = [l.strip() for l in text.splitlines() if l.strip()]
    
    for line in lines:
        if "http" in line.lower():
            continue
        if 5 <= len(line) <= 120:
            if not line.startswith(("download", "link", "size", "password", "pass:")):
                return line
    
    if lines:
        return lines[0][:120]
    
    return "Unknown"

def load_existing_from_file(path: str, url_set: Set[str], name_set: Set[str], file_id_set: Set[str]):
    """Ładuje istniejące wpisy z pliku (links.txt lub links2.txt)"""
    if not os.path.exists(path):
        log.info(f"📄 Plik {path} nie istnieje - zostanie utworzony przy pierwszym zapisie")
        return
    
    log.info(f"📖 Czytam istniejące wpisy z {path}...")
    
    with open(path, "r", encoding="utf-8") as f:
        content = f.read()
    
    # Wyciągnij wszystkie URLe
    for url in URL_RE.findall(content):
        if any(d in url.lower() for d in SUPPORTED_DOMAINS):
            url_set.add(url)
            url_set.add(normalize_url(url))
            
            file_id = extract_url_id(url)
            if file_id:
                file_id_set.add(file_id)
    
    # Wyciągnij wszystkie nazwy (linie zaczynające się od "Name:")
    for line in content.splitlines():
        if line.startswith("Name:"):
            name = line.replace("Name:", "").strip()
            name_set.add(normalize_name(name))
    
    log.info(f"   ✅ Znaleziono {len(url_set)} URLi i {len(name_set)} nazw")

def load_urls_from_file(path: str) -> Set[str]:
    """Ładuje i normalizuje URLe z pliku (accepted/rejected)"""
    if not os.path.exists(path):
        return set()
    
    urls = set()
    with open(path, "r", encoding="utf-8") as f:
        for line in f:
            line = line.strip()
            if not line or line.startswith('#'):
                continue
            
            found_urls = URL_RE.findall(line)
            if found_urls:
                for url in found_urls:
                    urls.add(url)
                    urls.add(normalize_url(url))
                    
                    file_id = extract_url_id(url)
                    if file_id:
                        urls.add(file_id)
            elif line.startswith('http'):
                urls.add(line)
                urls.add(normalize_url(line))
                file_id = extract_url_id(line)
                if file_id:
                    urls.add(file_id)
    
    return urls

def append_to_file(path: str, content: str):
    """Dopisuje do pliku"""
    with open(path, "a", encoding="utf-8") as f:
        f.write(content + "\n")

def append_entry_to_file(path: str, entry: Entry):
    """Dopisuje pojedynczy wpis do pliku (bez nadpisywania)"""
    with open(path, "a", encoding="utf-8") as f:
        f.write(
            f"Channel: {entry.channel}\n"
            f"Date: {entry.date.strftime('%d.%m.%Y %H:%M')}\n"
            f"Name: {entry.name}\n"
            f"URL: {entry.url}\n"
            f"Image: {entry.image}\n"
            f"Message ID: {entry.message_id}\n"
            f"{'-' * 80}\n\n"
        )

async def download_image(client: TelegramClient, msg, channel: str) -> str:
    """Pobiera obraz z wiadomości"""
    safe = re.sub(r"[^\w.-]+", "_", channel)
    folder = os.path.join(IMAGES_DIR, safe)
    os.makedirs(folder, exist_ok=True)
    
    if msg.media and isinstance(msg.media, MessageMediaPhoto):
        try:
            filename = f"{msg.id}_{datetime.now().strftime('%Y%m%d_%H%M%S')}.jpg"
            path = await client.download_media(msg, os.path.join(folder, filename))
            if path:
                rel_path = os.path.relpath(path, BASE_DIR).replace("\\", "/")
                log.debug(f"📷 Pobrano obraz: {rel_path}")
                return rel_path
        except Exception as e:
            log.error(f"❌ Błąd pobierania obrazu: {e}")
    
    return ""

def is_url_in_accepted_or_rejected(url: str) -> Optional[str]:
    """Sprawdza czy URL jest w accepted lub rejected (z normalizacją i ID)"""
    if url in accepted_urls:
        return "ACCEPTED"
    if url in rejected_urls:
        return "REJECTED"
    
    norm_url = normalize_url(url)
    if norm_url in accepted_urls:
        return "ACCEPTED_NORMALIZED"
    if norm_url in rejected_urls:
        return "REJECTED_NORMALIZED"
    
    file_id = extract_url_id(url)
    if file_id:
        if file_id in accepted_urls:
            return "ACCEPTED_FILE_ID"
        if file_id in rejected_urls:
            return "REJECTED_FILE_ID"
    
    return None

def is_already_in_links_txt(name: str, url: str) -> Optional[str]:
    """Sprawdza czy wpis już istnieje w links.txt"""
    nk = normalize_name(name)
    
    # Sprawdź dokładną nazwę
    if nk in existing_names:
        return f"EXISTING_NAME: {name}"
    
    # Sprawdź dokładny URL
    if url in existing_urls:
        return f"EXISTING_URL: {url}"
    
    # Sprawdź znormalizowany URL
    norm_url = normalize_url(url)
    if norm_url in existing_urls:
        return f"EXISTING_URL_NORMALIZED: {norm_url}"
    
    # Sprawdź file ID
    url_id = extract_url_id(url)
    if url_id and url_id in existing_file_ids:
        return f"EXISTING_FILE_ID: {url_id}"
    
    # Sprawdź podobne nazwy
    for existing_name in existing_names:
        # Odtwórz oryginalną nazwę (to tylko przybliżenie, ale lepsze niż nic)
        if is_similar_name(name, existing_name):
            return f"SIMILAR_NAME: '{existing_name}' vs '{name}'"
    
    return None

def is_already_in_links2_txt(url: str) -> bool:
    """Sprawdza czy URL już istnieje w links2.txt"""
    if url in existing_all_urls:
        return True
    
    norm_url = normalize_url(url)
    if norm_url in existing_all_urls:
        return True
    
    url_id = extract_url_id(url)
    if url_id:
        for existing_url in existing_all_urls:
            if extract_url_id(existing_url) == url_id:
                return True
    
    return False

# ================= MESSAGE HANDLING =================
async def handle_message_check_missing(client: TelegramClient, msg, chat):
    """Sprawdza czy wiadomość brakuje w plikach i dodaje jeśli tak"""
    if not msg.text:
        return
    
    urls = extract_urls(msg.text)
    if not urls:
        return
    
    url = urls[0]
    msg_date = msg.date.astimezone(timezone.utc)
    name = extract_name(msg.text)
    
    # ===== 1. SPRAWDŹ links2.txt (WSZYSTKIE) =====
    if not is_already_in_links2_txt(url):
        img = await download_image(client, msg, chat.title or "Unknown")
        
        entry_all = AllEntry(
            channel=chat.title or "Unknown",
            date=msg_date,
            name=name,
            url=url,
            image=img,
            message_id=msg.id,
            raw_text=msg.text
        )
        new_entries_all.append(entry_all)
        log.debug(f"➕ Nowy wpis dla links2.txt: {name[:50]}...")
    
    # ===== 2. SPRAWDŹ links.txt (Z FILTROWANIEM) =====
    
    # Sprawdź czy już istnieje
    existing_check = is_already_in_links_txt(name, url)
    if existing_check:
        log.debug(f"⏭️  Już w links.txt: {existing_check}")
        return
    
    # Sprawdź accepted/rejected
    status = is_url_in_accepted_or_rejected(url)
    if status:
        log.debug(f"⏭️  Pominięto (accepted/rejected): {url[:60]}...")
        return
    
    # Jeśli dotarliśmy tutaj - wpis BRAKUJE i POWINIEN być dodany
    img = await download_image(client, msg, chat.title or "Unknown")
    
    entry = Entry(
        channel=chat.title or "Unknown",
        date=msg_date,
        name=name,
        url=url,
        image=img,
        message_id=msg.id,
        raw_text=msg.text
    )
    new_entries.append(entry)
    
    # Dodaj do zbiorów istniejących (żeby nie dodawać duplikatów w tej samej sesji)
    existing_urls.add(url)
    existing_urls.add(normalize_url(url))
    existing_names.add(normalize_name(name))
    file_id = extract_url_id(url)
    if file_id:
        existing_file_ids.add(file_id)
    
    log.info(f"✅ NOWY wpis do dodania: {name} | {url[:50]}...")

async def handle_new_message_live(client: TelegramClient, msg, chat) -> tuple[bool, bool]:
    """Przetwarza NOWĄ wiadomość na żywo - zwraca (dodano_do_links, dodano_do_links2)"""
    if not msg.text:
        return False, False
    
    urls = extract_urls(msg.text)
    if not urls:
        return False, False
    
    url = urls[0]
    msg_date = msg.date.astimezone(timezone.utc)
    name = extract_name(msg.text)
    
    added_to_links = False
    added_to_links2 = False
    
    # ===== 1. SPRAWDŹ links2.txt =====
    if not is_already_in_links2_txt(url):
        img = await download_image(client, msg, chat.title or "Unknown")
        
        entry_all = AllEntry(
            channel=chat.title or "Unknown",
            date=msg_date,
            name=name,
            url=url,
            image=img,
            message_id=msg.id,
            raw_text=msg.text
        )
        
        # Dopisz od razu do links2.txt
        append_entry_to_file(OUTPUT_FILE_ALL, entry_all)
        existing_all_urls.add(url)
        existing_all_urls.add(normalize_url(url))
        added_to_links2 = True
        log.info(f"📝 Dodano do links2.txt: {name[:50]}...")
    
    # ===== 2. SPRAWDŹ links.txt =====
    existing_check = is_already_in_links_txt(name, url)
    if existing_check:
        log.debug(f"⏭️  Pominięto w links.txt: {existing_check}")
        append_to_file(
            DUPLICATES_FILE,
            f"[{msg_date.strftime('%Y-%m-%d %H:%M')}] {existing_check} | {name} | {url}"
        )
        return added_to_links, added_to_links2
    
    status = is_url_in_accepted_or_rejected(url)
    if status:
        log.debug(f"⏭️  Pominięto w links.txt: {status}")
        append_to_file(
            DUPLICATES_FILE,
            f"[{msg_date.strftime('%Y-%m-%d %H:%M')}] {status} | {name} | {url}"
        )
        return added_to_links, added_to_links2
    
    # Dodaj do links.txt
    img = await download_image(client, msg, chat.title or "Unknown")
    
    entry = Entry(
        channel=chat.title or "Unknown",
        date=msg_date,
        name=name,
        url=url,
        image=img,
        message_id=msg.id,
        raw_text=msg.text
    )
    
    append_entry_to_file(OUTPUT_FILE, entry)
    
    existing_urls.add(url)
    existing_urls.add(normalize_url(url))
    existing_names.add(normalize_name(name))
    file_id = extract_url_id(url)
    if file_id:
        existing_file_ids.add(file_id)
    
    added_to_links = True
    log.info(f"✅ Dodano do links.txt: {name} | {url[:50]}...")
    
    return added_to_links, added_to_links2

# ================= INITIAL FETCH =================
async def fetch_missing_from_history(client: TelegramClient):
    """Szuka brakujących wpisów w historii"""
    global history_loaded
    
    log.info("=" * 80)
    log.info("🔍 SZUKANIE BRAKUJĄCYCH WPISÓW W HISTORII")
    log.info("=" * 80)
    log.info("📝 Sprawdzam czego brakuje w links.txt i links2.txt")
    log.info("=" * 80)
    
    total_messages = 0
    
    for cid in MONITORED_CHANNELS:
        try:
            entity = await client.get_entity(int(cid))
            log.info(f"\n📡 Kanał: {entity.title}")
            log.info(f"🔍 Szukam brakujących wpisów...")
            
            channel_count = 0
            
            async for msg in client.iter_messages(entity, limit=None):
                total_messages += 1
                channel_count += 1
                
                await handle_message_check_missing(client, msg, entity)
                
                if channel_count % 100 == 0:
                    log.info(f"📊 Przeszukane: {channel_count} | Nowe w links.txt: {len(new_entries)} | Nowe w links2.txt: {len(new_entries_all)}")
                
                # Co 500 wiadomości zapisz nowe wpisy
                if channel_count % 500 == 0 and (new_entries or new_entries_all):
                    log.info("💾 Zapisywanie znalezionych wpisów...")
                    
                    # Dopisz do links.txt
                    if new_entries:
                        for entry in new_entries:
                            append_entry_to_file(OUTPUT_FILE, entry)
                        log.info(f"   ✅ Dopisano {len(new_entries)} do links.txt")
                        new_entries.clear()
                    
                    # Dopisz do links2.txt
                    if new_entries_all:
                        for entry in new_entries_all:
                            append_entry_to_file(OUTPUT_FILE_ALL, entry)
                        log.info(f"   ✅ Dopisano {len(new_entries_all)} do links2.txt")
                        new_entries_all.clear()
            
            log.info(f"\n✅ Kanał zakończony: {entity.title}")
            log.info(f"   📝 Przeszukane wiadomości: {channel_count}")
            
        except Exception as e:
            log.error(f"❌ Błąd przeszukiwania kanału {cid}: {e}", exc_info=True)
    
    log.info("\n" + "=" * 80)
    log.info("🎉 PRZESZUKIWANIE HISTORII ZAKOŃCZONE!")
    log.info("=" * 80)
    log.info(f"📊 Statystyki:")
    log.info(f"   • Przeszukane wiadomości: {total_messages}")
    log.info(f"   • Nowe w links.txt: {len(new_entries)}")
    log.info(f"   • Nowe w links2.txt: {len(new_entries_all)}")
    log.info("=" * 80)
    
    # Końcowy zapis nowych wpisów
    if new_entries:
        log.info("💾 Zapisywanie znalezionych wpisów do links.txt...")
        for entry in new_entries:
            append_entry_to_file(OUTPUT_FILE, entry)
        log.info(f"   ✅ Dopisano {len(new_entries)} wpisów")
        new_entries.clear()
    
    if new_entries_all:
        log.info("💾 Zapisywanie znalezionych wpisów do links2.txt...")
        for entry in new_entries_all:
            append_entry_to_file(OUTPUT_FILE_ALL, entry)
        log.info(f"   ✅ Dopisano {len(new_entries_all)} wpisów")
        new_entries_all.clear()
    
    history_loaded = True
    
    log.info("\n✅ Uzupełnianie zakończone!")
    log.info("🔄 Teraz przechodzę do monitorowania NOWYCH wiadomości...\n")

# ================= LIVE MONITORING =================
async def setup_live_monitoring(client: TelegramClient):
    """Konfiguruje nasłuchiwanie na nowe wiadomości"""
    log.info("=" * 80)
    log.info("👁️  MONITORING NOWYCH WIADOMOŚCI")
    log.info("=" * 80)
    log.info("🔔 Czekam na nowe wiadomości...\n")
    
    @client.on(events.NewMessage(chats=[int(c) for c in MONITORED_CHANNELS]))
    async def live_handler(event):
        chat = await event.get_chat()
        msg_date = event.message.date.astimezone(timezone.utc)
        
        log.info(f"\n📨 Nowa wiadomość z {chat.title} [{msg_date.strftime('%H:%M:%S')}]")
        
        added_to_links, added_to_links2 = await handle_new_message_live(client, event.message, chat)
        
        if added_to_links:
            log.info("✨ Dodano do links.txt!")
        else:
            log.info("⏭️  Pominięto w links.txt (już istnieje lub odrzucony)")
        
        if added_to_links2:
            log.info("✨ Dodano do links2.txt!")
        else:
            log.info("⏭️  Już istnieje w links2.txt")

# ================= MAIN =================
async def main():
    global accepted_urls, rejected_urls
    
    log.info("=" * 80)
    log.info("🤖 TELEGRAM SCRAPER - TRYB UZUPEŁNIANIA")
    log.info("=" * 80)
    log.info("📋 ETAP 1: Załaduj istniejące pliki")
    log.info("📋 ETAP 2: Szukaj brakujących wpisów w historii")
    log.info("📋 ETAP 3: Monitoruj nowe wiadomości")
    log.info("=" * 80)
    log.info("⚠️  NIE NADPISUJĘ plików - tylko DOPISUJĘ brakujące wpisy")
    log.info("=" * 80)
    
    # Załaduj listy accepted/rejected
    log.info("\n📂 Ładowanie list accepted/rejected...")
    accepted_urls = load_urls_from_file(ACCEPTED_FILE)
    rejected_urls = load_urls_from_file(REJECTED_FILE)
    log.info(f"   ✅ Zaakceptowane URL: {len(accepted_urls)}")
    log.info(f"   ❌ Odrzucone URL: {len(rejected_urls)}")
    
    # Załaduj istniejące wpisy
    log.info("\n📂 Ładowanie istniejących wpisów...")
    load_existing_from_file(OUTPUT_FILE, existing_urls, existing_names, existing_file_ids)
    load_existing_from_file(OUTPUT_FILE_ALL, existing_all_urls, set(), set())
    
    # Stwórz katalogi
    os.makedirs(IMAGES_DIR, exist_ok=True)
    
    # Upewnij się, że pliki istnieją (stwórz puste nagłówki jeśli nie)
    if not os.path.exists(OUTPUT_FILE):
        with open(OUTPUT_FILE, "w", encoding="utf-8") as f:
            f.write(f"# Wygenerowano: {datetime.now().strftime('%Y-%m-%d %H:%M:%S')}\n")
            f.write("=" * 80 + "\n\n")
        log.info(f"📄 Utworzono nowy plik: {OUTPUT_FILE}")
    
    if not os.path.exists(OUTPUT_FILE_ALL):
        with open(OUTPUT_FILE_ALL, "w", encoding="utf-8") as f:
            f.write(f"# WSZYSTKIE wpisy (bez filtrowania)\n")
            f.write(f"# Wygenerowano: {datetime.now().strftime('%Y-%m-%d %H:%M:%S')}\n")
            f.write("=" * 80 + "\n\n")
        log.info(f"📄 Utworzono nowy plik: {OUTPUT_FILE_ALL}")
    
    # Połącz z Telegramem
    log.info("\n🔌 Łączenie z Telegramem...")
    client = TelegramClient(SESSION_PATH, API_ID, API_HASH)
    await client.start()
    
    log.info("✅ Połączono pomyślnie!\n")
    
    # ETAP 1: Szukaj brakujących w historii
    await fetch_missing_from_history(client)
    
    # ETAP 2: Włącz monitoring na żywo
    await setup_live_monitoring(client)
    
    # Utrzymuj połączenie
    await client.run_until_disconnected()

if __name__ == "__main__":
    try:
        asyncio.run(main())
    except KeyboardInterrupt:
        log.info("\n\n👋 Bot zatrzymany przez użytkownika")
        
        # Zapisz pozostałe nowe wpisy
        if new_entries:
            log.info("💾 Zapisywanie pozostałych wpisów do links.txt...")
            for entry in new_entries:
                append_entry_to_file(OUTPUT_FILE, entry)
            log.info(f"✅ Dopisano {len(new_entries)} wpisów")
        
        if new_entries_all:
            log.info("💾 Zapisywanie pozostałych wpisów do links2.txt...")
            for entry in new_entries_all:
                append_entry_to_file(OUTPUT_FILE_ALL, entry)
            log.info(f"✅ Dopisano {len(new_entries_all)} wpisów")
        
        log.info("✅ Wszystkie dane zostały zapisane")
    except Exception as e:
        log.error(f"\n❌ Krytyczny błąd: {e}", exc_info=True)