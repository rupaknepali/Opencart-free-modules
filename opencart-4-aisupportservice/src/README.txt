AI Support Microservice Bridge (FastAPI + pgvector) for OpenCart 4.1.x
Author: Rupak Nepali (https://webocreation.com)
Version: 1.0.0

Installation:
1. Start the companion Python FastAPI + PostgreSQL (pgvector) Docker stack from rag-service/ (`docker compose up -d --build`).
2. Upload aisupportservice.ocmod.zip via Extensions -> Installer, then click Install (+).
3. Go to Extensions -> Extensions -> Modules -> AI Support Microservice Bridge -> Install and Edit.
4. Set Service URL (default http://rag_api:8100), Shared Token, and LLM provider, then Test Connection & Sync Store to pgvector.
