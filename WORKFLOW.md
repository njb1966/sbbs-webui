Below is a concrete, step‑by‑step plan for:

- Using **Synchronet** as the canonical backend (users + messages),  
- Building a **web front end** that talks to it,  
- Having **one login / one identity**,  
- And evolving it incrementally with AI assistance as you go.

I’ll break it into:

1. High-level architecture  
2. User + message workflow diagrams (how it actually flows)  
3. Step‑by‑step implementation phases  
4. Where/when to lean on AI for help  

You can paste this into a doc and treat it as your project roadmap.

---

## 1. High-Level Architecture

**Core decision:**  
- **Synchronet is the single source of truth** for:
  - User accounts (handles, passwords, permissions)
  - Message groups/areas
  - Threads/posts

The **web app** becomes:

- A UI and API wrapper that:
  - Authenticates via Synchronet
  - Reads messages from Synchronet message bases
  - Writes new posts/replies into Synchronet

**Stack choice:** (to keep aligned with your LAMP world)

- Synchronet BBS running on Debian (already fine)
- Apache/Nginx + **PHP** (or Python/Flask if you prefer) for the web app
- Communication between web app and Synchronet via:
  - **Synchronet JS “service” scripts** that expose JSON endpoints, OR
  - **SMB-based utilities** called by PHP, OR
  - A combination (simpler to start with JS services)

For this plan, I’ll assume:

- Web app: **PHP** (plain or simple framework)  
- Integration: **Synchronet JavaScript services** providing HTTP/JSON endpoints

You can swap PHP for Python/Flask without changing the overall design.

---

## 2. Workflows & Diagrams

### 2.1. Login & Session Workflow (Single Sign-On with BBS Users)

**Goal:** One login. User’s handle/password in BBS = handle/password for web.

**Flow:**

```text
[Browser] 
   |
   | 1. POST /login (handle, password)
   v
[Web App (PHP)]
   |
   | 2. Call Synchronet Auth Service
   |    (over HTTP/JSON or local socket)
   v
[Synchronet JS Auth Service]
   |
   | 3. Verify credentials against BBS user DB
   |    - If valid: return user_id, groups, flags, etc.
   |    - If invalid: return error
   v
[Web App]
   |
   | 4. If valid:
   |    - Create web session (PHP session cookie)
   |    - Store BBS user_id / handle in session
   |    Return success
   |
   | 5. If invalid:
   |    Return login error
   v
[Browser]
   |
   | 6. User now has a web session tied to BBS identity
```

**Key point:** the web app never stores its own password hashes; it defers to Synchronet on authentication.

---

### 2.2. Viewing Message Areas & Threads

**Goal:** Web user sees “categories” and “threads” that map directly to Synchronet’s message groups/areas and message threads.

**Flow:**

```text
[Browser]
   |
   | 1. GET /areas
   v
[Web App]
   |
   | 2. Call Synchronet Areas Service
   |    -> "list all message groups and sub-boards"
   v
[Synchronet JS Areas Service]
   |
   | 3. Read msg_area configuration
   |    Build JSON of groups/areas user can access
   v
[Web App]
   |
   | 4. Render HTML: listing groups/areas
   v
[Browser]
```

For a specific area:

```text
[Browser]
   |
   | 1. GET /area/{area_id}
   v
[Web App]
   |
   | 2. Call Synchronet Threads Service
   |    -> "list threads in this area"
   v
[Synchronet JS Threads Service]
   |
   | 3. Use MsgBase APIs to:
   |    - Scan messages
   |    - Group by thread_id/root messages
   |    - Return JSON: [ {thread_id, subject, last_post_time, reply_count, ...}, ...]
   v
[Web App]
   |
   | 4. Render HTML: thread list for that area
   v
[Browser]
```

Viewing a thread:

```text
[Browser]
   |
   | 1. GET /thread/{area_id}/{thread_id}
   v
[Web App]
   |
   | 2. Call Synchronet Thread Messages Service
   v
[Synchronet JS Thread Messages Service]
   |
   | 3. Fetch all messages in that thread
   |    - Use MsgBase to read headers/bodies
   |    - Return JSON: ordered posts [{msg_num, from, subject, body, when_written}, ...]
   v
[Web App]
   |
   | 4. Render HTML: posts in that thread
   v
[Browser]
```

---

### 2.3. Posting a New Thread or Reply

**Goal:** When user posts via web, a real BBS message is created.

**Flow:**

```text
[Browser]
   |
   | 1. POST /thread/new (area_id, subject, body)
   v
[Web App]
   |
   | 2. Check session: user must be logged in
   | 3. Call Synchronet Post Service
   |    -> include: user_id or handle, area_id, subject, body
   v
[Synchronet JS Post Service]
   |
   | 4. Use BBS APIs:
   |    - Open message base for area_id
   |    - Create new message header/body under that user
   |    - Assign new thread_id or root message ID
   | 5. Return success + new msg_num/thread_id
   v
[Web App]
   |
   | 6. Redirect back to thread or area page
   v
[Browser]
```

Replying is similar, but includes `reply_to_msg_num` or `thread_id`.

---

## 3. Step-by-Step Implementation Plan

### Phase 0 – Prep & Decisions

1. **Confirm stack choices:**
   - BBS: Synchronet (install/upgrade on VPS)
   - Web app: PHP (plain or minimal MVC)
   - Communication: Synchronet JS services returning JSON

2. **Define a small set of message areas** for v1:
   - e.g., `GENERAL`, `TECH`, `CREATIVE`, `SYSOP`

3. **Set up a test Synchronet instance** (if you don’t want to risk a production one) for development.

---

### Phase 1 – Synchronet Services (Backend API Layer)

**Goal:** Expose a thin JSON API from Synchronet that the web app will use.

You’ll write a few **Synchronet JS scripts** to act as services.

#### 1. Auth Service (`auth_service.js`)

- Input: JSON `{ handle, password }`
- Process:
  - Use `system.matchuser(handle)` + `User` object to verify credentials.
  - Or call Synchronet’s built-in auth logic.
- Output on success:  
  `{ success: true, user_id: <num>, handle: "<name>", groups: [...], flags: {...} }`
- Output on failure:  
  `{ success: false, error: "Invalid credentials" }`

You expose this as:
- HTTP endpoint via Synchronet web server (e.g., `/api/auth`), OR
- A TCP service that your web app calls.

#### 2. Areas Service (`areas_service.js`)

- Output JSON like:
  ```json
  {
    "groups": [
      {
        "code": "GENERAL",
        "name": "General Discussion",
        "subboards": [
          {"code": "GEN", "name": "Lobby"},
          {"code": "TECH", "name": "Tech Talk"}
        ]
      }
    ]
  }
  ```
- Use `msg_area.grp_list` and `msg_area.sub_list` to gather info.

#### 3. Threads Service (`threads_service.js`)

- Input: `area_code`, optional pagination
- Use `MsgBase` to:
  - Open the message base
  - Scan messages
  - Group by thread (or root messages)
- Output: list of threads with minimal metadata.

#### 4. Thread Messages Service (`thread_messages_service.js`)

- Input: `area_code`, `thread_id`
- Return ordered list of posts in that thread.

#### 5. Post Service (`post_service.js`)

- Input: `area_code`, `user_id` or `handle`, `subject`, `body`, optional `reply_to`
- Use `MsgBase.save_msg()` or equivalent to create the message.
- Return success + IDs.

**AI assistance use:**  
You can ask AI (like me) to help write these JS scripts, given Synchronet docs, and refine them iteratively as you debug.

---

### Phase 2 – Web App Skeleton (PHP Side)

**Goal:** Build a minimal PHP app that talks to those services.

#### 1. Basic Routing / Structure

- `/` → home (list groups/areas)
- `/area/{area_code}` → thread list
- `/thread/{area_code}/{thread_id}` → posts
- `/login`, `/logout`
- `/thread/new`, `/reply/{msg_num}`

You can do this with:

- Plain PHP + `mod_rewrite` (simple pattern routing), or
- A micro-framework like Slim or Lumen, if you’re comfortable.

#### 2. Config File

`config.php`:

- API endpoints:
  - `AUTH_API_URL`
  - `AREAS_API_URL`
  - `THREADS_API_URL`
  - `MESSAGES_API_URL`
  - `POST_API_URL`
- Optionally: API keys or shared secret (if you want to secure your BBS services).

#### 3. Session Management

- Use PHP sessions:
  - On login success, store:
    - `$_SESSION['bbs_user_id']`
    - `$_SESSION['handle']`
  - Use these to gate posting endpoints.

---

### Phase 3 – Implementing the Flows

#### 3.1. Login

- `POST /login`:
  - Grab handle/password.
  - `curl` to `AUTH_API_URL` with JSON payload.
  - Parse response:
    - If `success: true` → set session + redirect to home.
    - Else → show error.

#### 3.2. List Areas

- `GET /`:
  - Call `AREAS_API_URL`, get JSON.
  - Render with HTML template: groups → subboards list.

#### 3.3. List Threads in Area

- `GET /area/{area_code}`:
  - Validate session optionally (you might allow anonymous reading).
  - Call `THREADS_API_URL?area={area_code}`.
  - Render list.

#### 3.4. Show Thread

- `GET /thread/{area_code}/{thread_id}`:
  - Call `MESSAGES_API_URL?area={area_code}&thread={id}`.
  - Render posts in a simple, readable layout.

#### 3.5. New Thread / Reply

- `GET /thread/new?area={area_code}`:
  - Show form (subject, body).

- `POST /thread/new`:
  - Require logged-in session.
  - Send JSON to `POST_API_URL` with:
    - `area_code`
    - `user_id` (from session)
    - `subject`
    - `body`
  - On success → redirect to new thread.

- `POST /reply`:
  - Similar, but includes `reply_to` or `thread_id`.

**AI assistance use:**  
You can have AI generate the initial PHP code for each route that calls the appropriate Synchronet service, then refine.

---

### Phase 4 – Theming & BBS Flavor

Once the core works:

- Apply a **CSS theme**:
  - Dark background
  - Monospace fonts
  - ANSI-inspired color palette (e.g., Solarized-like)
- Add:
  - “Sysop’s Log” area or page
  - BBS-style welcome banner
  - “Node” concept (just fun UI touches)

Later enhancements:

- Show whether user is online (query Synchronet?).
- Link to telnet/SSH addresses for “full BBS experience.”
- Create per-user settings pages that just map to BBS flags where reasonable.

---

### Phase 5 – Security & Hardening

- Restrict Synchronet services:
  - Bind them to localhost or internal network only.
  - Use shared secret/API key the web app includes in each call.
- Throttle posting and log IPs to mitigate spam.
- Add CSRF protection in your forms.

---

## 4. Using AI as a Development Partner

You can structure your dev work as **small, AI-friendly tasks**. Examples:

- “Help me write a Synchronet JS script that authenticates a user by handle/password and returns JSON.”
- “Given this output format from my `AREAS_API_URL`, generate a PHP script that calls it and renders a simple HTML area list.”
- “Here’s the error log from my Synchronet JS script; help me debug why MsgBase is failing to open.”
- “Improve this CSS to look more like an ANSI terminal theme.”

Each time you hit a specific, bounded task—script, endpoint, template, CSS tweak—you can paste your current code and ask for changes/fixes.

---

## 5. Summary Checklist (In Order)

You can literally turn this into a to‑do list:

**Phase 0**
- [ ] Install/verify Synchronet on VPS
- [ ] Decide web stack (PHP / Python)
- [ ] Define initial message areas

**Phase 1 – Synchronet services**
- [ ] Write `auth_service.js`
- [ ] Write `areas_service.js`
- [ ] Write `threads_service.js`
- [ ] Write `thread_messages_service.js`
- [ ] Write `post_service.js`
- [ ] Configure these as HTTP/JSON endpoints in Synchronet’s web server (or as TCP services)

**Phase 2 – Web skeleton**
- [ ] Create basic PHP project / vhost
- [ ] Implement `/login` + session handling
- [ ] Implement `/` → list areas using `AREAS_API_URL`
- [ ] Implement `/area/{area_code}` → threads using `THREADS_API_URL`
- [ ] Implement `/thread/{area_code}/{thread_id}` → posts
- [ ] Implement `/thread/new` + `/reply` calling `POST_API_URL`

**Phase 3 – Polish**
- [ ] Add basic CSS theme (retro/BBS)
- [ ] Add “Sysop’s Log” and simple nav
- [ ] Add logout, basic profile view

**Phase 4 – Security & refinement**
- [ ] Restrict Synchronet API services to safe network scope
- [ ] Add CSRF, rate limiting
- [ ] Iterate UI/UX based on your own use

---
