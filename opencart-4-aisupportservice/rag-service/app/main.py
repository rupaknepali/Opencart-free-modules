import hashlib
import html
import io
import json
import math
import os
import re
from typing import Any, List, Optional

import httpx
import psycopg
from fastapi import Depends, FastAPI, File, Form, Header, HTTPException, UploadFile
from pgvector.psycopg import register_vector
from pydantic import BaseModel, Field
from pypdf import PdfReader

DATABASE_URL = os.environ.get("DATABASE_URL", "postgresql://raguser:rag_dev_password@pgvector:5432/aisupport")
SERVICE_TOKEN = os.environ.get("RAG_SERVICE_TOKEN", "oc-rag-bridge-secret")
VECTOR_DIMS = 1536

STOPWORDS = {
    "a", "an", "and", "are", "as", "at", "be", "by", "buy", "can", "check", "do", "does",
    "for", "from", "help", "how", "i", "if", "in", "is", "it", "me", "my", "need", "of",
    "on", "or", "order", "orders", "our", "please", "sell", "selling", "shop", "status",
    "store", "tell", "the", "this", "to", "want", "we", "what", "when", "where", "which",
    "who", "why", "will", "with", "you", "your", "about", "have"
}

app = FastAPI(title="OpenCart AI Support RAG Service", version="1.0.0")


def verify_token(x_api_key: str = Header(default="")):
    if SERVICE_TOKEN and x_api_key != SERVICE_TOKEN:
        raise HTTPException(status_code=401, detail="Invalid RAG service token")


def get_conn():
    conn = psycopg.connect(DATABASE_URL, autocommit=True)
    register_vector(conn)
    return conn


def init_db():
    with psycopg.connect(DATABASE_URL, autocommit=True) as conn:
        conn.execute("CREATE EXTENSION IF NOT EXISTS vector")
        register_vector(conn)
        conn.execute(f"""
            CREATE TABLE IF NOT EXISTS rag_documents (
                doc_id SERIAL PRIMARY KEY,
                source_type VARCHAR(32) NOT NULL DEFAULT 'custom',
                source_ref_id INTEGER NOT NULL DEFAULT 0,
                title TEXT NOT NULL,
                url TEXT NOT NULL DEFAULT '',
                chunk_count INTEGER NOT NULL DEFAULT 0,
                date_synced TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                UNIQUE (source_type, source_ref_id, title)
            )
        """)
        conn.execute(f"""
            CREATE TABLE IF NOT EXISTS rag_chunks (
                chunk_id SERIAL PRIMARY KEY,
                doc_id INTEGER NOT NULL REFERENCES rag_documents(doc_id) ON DELETE CASCADE,
                title TEXT NOT NULL,
                url TEXT NOT NULL DEFAULT '',
                chunk_index INTEGER NOT NULL DEFAULT 0,
                chunk_text TEXT NOT NULL,
                embedding vector({VECTOR_DIMS}) NOT NULL
            )
        """)
        conn.execute("""
            CREATE INDEX IF NOT EXISTS idx_rag_chunks_fts
            ON rag_chunks USING GIN (to_tsvector('english', title || ' ' || chunk_text))
        """)


@app.on_event("startup")
def on_startup():
    init_db()


def clean_text(raw: str) -> str:
    decoded = html.unescape(html.unescape(raw or ""))
    with_breaks = re.sub(r"(?i)<(?:br\s*/?|/p|/li|/h[1-6])>", "\n", decoded)
    stripped = re.sub(r"<[^>]+>", " ", with_breaks)
    stripped = re.sub(r"[ \t]+", " ", stripped)
    return re.sub(r"\n{3,}", "\n\n", stripped).strip()


def split_chunks(text: str, max_chars: int = 650, overlap: int = 100) -> List[str]:
    clean = clean_text(text)
    if not clean:
        return []
    if len(clean) <= max_chars:
        return [clean]
    chunks: List[str] = []
    pos = 0
    total = len(clean)
    while pos < total:
        end = min(total, pos + max_chars)
        piece = clean[pos:end]
        if end < total:
            br = max(piece.rfind("\n"), piece.rfind(". "))
            if br > int(max_chars * 0.45):
                piece = piece[: br + 1]
        piece = piece.strip()
        if piece:
            chunks.append(piece)
        step = max(1, len(piece) - overlap)
        pos += step
        if pos + overlap >= total and pos < total:
            tail = clean[pos:].strip()
            if tail and tail not in chunks:
                chunks.append(tail)
            break
    return chunks


def tokenize(text: str) -> List[str]:
    return [w for w in re.findall(r"[a-z0-9]{2,}", text.lower()) if w not in STOPWORDS]


def hashed_vector(text: str, dims: int = VECTOR_DIMS) -> List[float]:
    vec = [0.0] * dims
    tokens = tokenize(text)
    if not tokens:
        tokens = ["empty"]
    for tok in tokens:
        features = [tok] + [tok[i : i + 3] for i in range(max(0, len(tok) - 2))]
        for feat in features:
            digest = hashlib.sha256(feat.encode("utf-8")).digest()
            idx = int.from_bytes(digest[:4], "little") % dims
            sign = 1.0 if (digest[4] & 1) == 0 else -1.0
            weight = 1.5 if feat == tok else 0.5
            vec[idx] += sign * weight
    norm = math.sqrt(sum(v * v for v in vec))
    return [v / norm for v in vec] if norm > 0 else vec


async def compute_embedding(text: str, provider: str = "offline", api_key: str = "") -> List[float]:
    key = api_key.strip()
    if provider == "openai" and key:
        async with httpx.AsyncClient(timeout=8.0) as client:
            r = await client.post(
                "https://api.openai.com/v1/embeddings",
                headers={"Authorization": f"Bearer {key}"},
                json={"model": "text-embedding-3-small", "input": text[:4000]},
            )
            if r.status_code == 200:
                emb = r.json().get("data", [{}])[0].get("embedding")
                if isinstance(emb, list) and len(emb) == VECTOR_DIMS:
                    return emb
    return hashed_vector(text)


class DocumentIn(BaseModel):
    source_type: str = "custom"
    source_ref_id: int = 0
    title: str
    url: str = ""
    content: str
    embedding_provider: str = "offline"
    api_key: str = ""


class ChatIn(BaseModel):
    question: str
    order_context: Optional[dict[str, Any]] = None
    provider: str = "offline"
    api_key: str = ""
    model: str = "gpt-4o-mini"
    embedding_provider: str = "offline"
    top_k: int = Field(default=4, ge=1, le=8)


@app.get("/health", dependencies=[Depends(verify_token)])
def health():
    with get_conn() as conn:
        docs = conn.execute("SELECT COUNT(*) FROM rag_documents").fetchone()[0]
        chunks = conn.execute("SELECT COUNT(*) FROM rag_chunks").fetchone()[0]
        pgv = conn.execute("SELECT extversion FROM pg_extension WHERE extname = 'vector'").fetchone()
    return {"status": "ok", "pgvector": pgv[0] if pgv else "missing", "docs": docs, "chunks": chunks}


@app.get("/documents", dependencies=[Depends(verify_token)])
def list_documents():
    with get_conn() as conn:
        rows = conn.execute(
            "SELECT doc_id, source_type, source_ref_id, title, url, chunk_count, date_synced::text "
            "FROM rag_documents ORDER BY doc_id DESC LIMIT 150"
        ).fetchall()
    return {
        "documents": [
            {
                "doc_id": r[0],
                "source_type": r[1],
                "source_ref_id": r[2],
                "title": r[3],
                "url": r[4],
                "chunk_count": r[5],
                "date_synced": r[6],
            }
            for r in rows
        ]
    }


@app.delete("/documents/{doc_id}", dependencies=[Depends(verify_token)])
def delete_document(doc_id: int):
    with get_conn() as conn:
        conn.execute("DELETE FROM rag_documents WHERE doc_id = %s", (doc_id,))
    return {"deleted": doc_id}


async def store_document(source_type: str, source_ref_id: int, title: str, url: str, text: str, embed_provider: str, api_key: str) -> int:
    chunks = split_chunks(text)
    if not chunks:
        return 0
    with get_conn() as conn:
        if source_ref_id > 0:
            row = conn.execute(
                "SELECT doc_id FROM rag_documents WHERE source_type = %s AND source_ref_id = %s LIMIT 1",
                (source_type, source_ref_id),
            ).fetchone()
        else:
            row = conn.execute(
                "SELECT doc_id FROM rag_documents WHERE source_type = %s AND source_ref_id = 0 AND title = %s LIMIT 1",
                (source_type, title),
            ).fetchone()
        if row:
            doc_id = row[0]
            conn.execute(
                "UPDATE rag_documents SET title = %s, url = %s, chunk_count = %s, date_synced = NOW() WHERE doc_id = %s",
                (title, url, len(chunks), doc_id),
            )
            conn.execute("DELETE FROM rag_chunks WHERE doc_id = %s", (doc_id,))
        else:
            doc_id = conn.execute(
                "INSERT INTO rag_documents (source_type, source_ref_id, title, url, chunk_count) VALUES (%s, %s, %s, %s, %s) RETURNING doc_id",
                (source_type, source_ref_id, title, url, len(chunks)),
            ).fetchone()[0]

        for idx, ch_text in enumerate(chunks):
            vec = await compute_embedding(f"{title}\n{ch_text}", embed_provider, api_key)
            conn.execute(
                "INSERT INTO rag_chunks (doc_id, title, url, chunk_index, chunk_text, embedding) VALUES (%s, %s, %s, %s, %s, %s::vector)",
                (doc_id, title, url, idx, ch_text, json.dumps([round(float(x), 6) for x in vec])),
            )
    return len(chunks)


@app.post("/ingest/document", dependencies=[Depends(verify_token)])
async def ingest_document(doc: DocumentIn):
    count = await store_document(doc.source_type, doc.source_ref_id, doc.title.strip(), doc.url.strip(), doc.content, doc.embedding_provider, doc.api_key)
    return {"title": doc.title, "chunks_indexed": count}


@app.post("/ingest/upload", dependencies=[Depends(verify_token)])
async def ingest_upload(
    file: UploadFile = File(...),
    title: str = Form(default=""),
    url: str = Form(default=""),
):
    raw = await file.read()
    fname = (file.filename or "manual.txt").lower()
    if fname.endswith(".pdf"):
        reader = PdfReader(io.BytesIO(raw))
        extracted = "\n\n".join((p.extract_text() or "") for p in reader.pages)
    else:
        extracted = raw.decode("utf-8", errors="replace")
    doc_title = title.strip() or (file.filename or "Uploaded Manual")
    count = await store_document("upload", 0, doc_title, url.strip(), extracted, "offline", "")
    if count == 0:
        raise HTTPException(status_code=400, detail="No readable text extracted from uploaded file")
    return {"title": doc_title, "chunks_indexed": count}


async def call_llm(provider: str, api_key: str, model: str, system: str, user_msg: str) -> str:
    if not api_key.strip() or provider == "offline":
        return ""
    async with httpx.AsyncClient(timeout=15.0) as client:
        if provider == "openai":
            r = await client.post(
                "https://api.openai.com/v1/chat/completions",
                headers={"Authorization": f"Bearer {api_key}"},
                json={"model": model, "temperature": 0.2, "max_tokens": 500, "messages": [{"role": "system", "content": system}, {"role": "user", "content": user_msg}]},
            )
            if r.status_code == 200:
                return (r.json()["choices"][0]["message"]["content"] or "").strip()
        elif provider == "anthropic":
            r = await client.post(
                "https://api.anthropic.com/v1/messages",
                headers={"x-api-key": api_key, "anthropic-version": "2023-06-01"},
                json={"model": model, "max_tokens": 500, "system": system, "messages": [{"role": "user", "content": user_msg}]},
            )
            if r.status_code == 200:
                return (r.json()["content"][0]["text"] or "").strip()
        elif provider == "gemini":
            r = await client.post(
                f"https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent?key={api_key}",
                json={"systemInstruction": {"parts": [{"text": system}]}, "contents": [{"role": "user", "parts": [{"text": user_msg}]}], "generationConfig": {"temperature": 0.2, "maxOutputTokens": 500}},
            )
            if r.status_code == 200:
                return (r.json()["candidates"][0]["content"]["parts"][0]["text"] or "").strip()
    return ""


@app.post("/chat", dependencies=[Depends(verify_token)])
async def chat(req: ChatIn):
    order_ctx = req.order_context or {}
    q_terms = tokenize(req.question)
    chunks_out: List[dict[str, Any]] = []

    if not order_ctx:
        raw_vec = await compute_embedding(req.question, req.embedding_provider, req.api_key)
        q_vec = json.dumps([round(float(x), 6) for x in raw_vec])
        ts_query = " | ".join(q_terms) if q_terms else "support"
        with get_conn() as conn:
            rows = conn.execute(
                """
                SELECT chunk_id, doc_id, title, url, chunk_text,
                       GREATEST(0.0, 1.0 - (embedding <=> %s::vector)) AS vec_score,
                       ts_rank_cd(to_tsvector('english', title || ' ' || chunk_text), to_tsquery('english', %s)) AS fts_score
                FROM rag_chunks
                ORDER BY (GREATEST(0.0, 1.0 - (embedding <=> %s::vector)) * 0.6 +
                          ts_rank_cd(to_tsvector('english', title || ' ' || chunk_text), to_tsquery('english', %s)) * 0.4) DESC
                LIMIT %s
                """,
                (q_vec, ts_query, q_vec, ts_query, req.top_k),
            ).fetchall()

        for cid, did, title, url, ctext, vscore, fscore in rows:
            hay = (title + " " + ctext).lower()
            hits = sum(1 for t in q_terms if t in hay)
            hybrid = (float(vscore) * 0.55) + (min(1.0, float(fscore)) * 0.45)
            if (hits >= 2 or (len(q_terms) < 3 and hits >= 1)) and hybrid >= 0.12:
                chunks_out.append({"chunk_id": cid, "doc_id": did, "title": title, "url": url, "chunk_text": ctext, "score": round(hybrid, 4)})

    context_blocks = [f"[Policy #{i+1}: {c['title']}]\n{c['chunk_text']}" for i, c in enumerate(chunks_out)]
    if order_ctx.get("verified"):
        context_blocks.append(f"[Verified Customer Order #{order_ctx['order_id']}]\nStatus: {order_ctx['status']}, Total: {order_ctx['total']}, Placed: {order_ctx['date_added']}")
    elif order_ctx.get("error"):
        context_blocks.append(f"[Order Verification Result]: {order_ctx['error']}")

    used_provider = req.provider
    answer = ""
    if context_blocks and req.provider != "offline" and req.api_key.strip():
        sys_prompt = "You are a grounded customer support agent. Answer ONLY from <context>, cite titles in brackets, and refuse if <context> lacks the answer."
        user_prompt = "<context>\n" + "\n\n".join(context_blocks) + f"\n</context>\n\n<user_question>\n{req.question}\n</user_question>"
        answer = await call_llm(req.provider, req.api_key, req.model, sys_prompt, user_prompt)
        if not answer:
            used_provider = f"{req.provider} (fallback)"

    if not answer:
        used_provider = "offline" if req.provider == "offline" or not req.api_key.strip() else used_provider
        parts = []
        if order_ctx.get("verified"):
            parts.append(f"Verified Order #{order_ctx['order_id']}: Status is \"{order_ctx['status']}\", Total {order_ctx['total']} (Placed {order_ctx['date_added']}).")
        elif order_ctx.get("error"):
            parts.append(order_ctx["error"])
        if chunks_out:
            top = chunks_out[0]
            excerpt = top["chunk_text"][:380] + ("..." if len(top["chunk_text"]) > 380 else "")
            parts.append(f"From our \"{top['title']}\" policy (pgvector hybrid score {top['score']}): {excerpt}")
        elif not parts:
            parts.append('I could not find a confirmed store policy answering that question in our vector index. Use "Talk to a Human" below to reach our support team directly.')
        answer = "\n\n".join(parts)

    seen = set()
    sources = []
    for c in chunks_out:
        key = (c["title"], c["url"])
        if key not in seen:
            seen.add(key)
            sources.append({"title": c["title"], "url": c["url"]})

    return {"answer": answer, "sources": sources, "provider": used_provider, "retrieved": len(chunks_out)}
