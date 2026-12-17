AI Support Microservice Bridge (FastAPI + pgvector) for OpenCart 3.0.x
Author: Rupak Nepali (https://webocreation.com)
Version: 1.0.0

Installation:
1. Run the Docker stack in rag-service/ (`docker compose up -d --build`).
2. Upload upload/ or install aisupportservice.ocmod.zip via Extensions -> Installer.
3. Go to Extensions -> Extensions -> Modules -> AI Support Microservice Bridge -> Install and Edit.
4. Set Service URL (http://host.docker.internal:8100 or http://rag_api:8100), Shared Token, and Sync Store to pgvector.
