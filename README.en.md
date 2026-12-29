# FrigateHub

![Symcon](https://img.shields.io/badge/Symcon-PHP%20module-blue)
![Module version](https://img.shields.io/badge/Module-0.19.0-informational)
![Symcon version](https://img.shields.io/badge/Symcon-9.0%2B-informational)
![License](https://img.shields.io/badge/License-PolyForm%20Noncommercial%201.0.0-orange)
[![PayPal](https://img.shields.io/badge/PayPal-Donate-blue?logo=paypal)](https://paypal.me/DietmarGureth)

*Deutsch: [README.md](README.md)*

[Frigate](https://frigate.video) in Symcon: Frigate is an open-source video surveillance system
(NVR) with AI object detection. FrigateHub brings its detections per camera and zone into Symcon as
variables and lets you switch detection, recording, masks and zones from there.

FrigateHub is also the way to cameras that are otherwise hard to integrate into Symcon: every camera
with an RTSP stream – Mobotix, Axis, Hikvision, Dahua, Reolink, Instar, Foscam, Doorbird, Ubiquiti,
TP-Link Tapo or no-name – becomes a Symcon camera with live video, recordings, archive and events,
without a Symcon module from the manufacturer. Pure cloud cameras without RTSP (Ring, Blink, Arlo,
Nest) usually do not work.

The module follows the language of your Symcon installation (English or German).

## What does this module do?

Frigate detects people, cars, animals, packages and more in the camera images and reports this via
MQTT. FrigateHub sits below Symcon's own MQTT server (or an MQTT client) and creates per camera:

| Variable | Meaning |
|---|---|
| Frigate reachable | Frigate is connected to the MQTT server (`frigate/available`) |
| Camera online | the camera's detect stream is running (`…/status/detect`) |
| Motion | Frigate currently sees motion |
| Alert / Detection | Frigate's review status: alert, or alert or detection (`…/review_status`) |
| Last alert, last detection, last object | time, objects, name (face/plate) and zone as text |
| People, cars, … | count per object class as soon as Frigate reports it |
| _Zone_: people, … | count per zone; the instance learns zones from the events |
| Sound … | audio detection, if enabled in Frigate |
| Switches | object detection, recording, snapshots, motion detection, masks, zones … |
| Motion threshold, motion: minimum area | Frigate's `motion.threshold`/`contour_area`, adjustable by slider |
| Recognized person, license plate, classification | Frigate's face recognition, license plate recognition and custom classification models, with score |
| AI description, AI assessment | Frigate's generative AI (GenAI): title and summary of an event, assessment normal/suspicious/dangerous |
| Unseen alerts / detections (24 h) | what is not yet reviewed in Frigate; synchronized with Frigate every minute — confirmed in Frigate counts as seen in Symcon and vice versa |
| Snapshot (media object) | image of the last detection (via MQTT) or, on demand, the live image |

In addition there is a **Frigate server** instance for the server itself:

| Variable | Meaning |
|---|---|
| Frigate reachable | Frigate is connected to the MQTT server (`frigate/available`) |
| Latest version | “up to date” or “0.19.0 available” as soon as Frigate knows a newer one |
| Recordings storage free | free space below `/media/frigate/recordings` in GB |
| Faulty cameras, camera state | count and plain text: cameras without frames or with a poor/unusable connection |
| Recording OK, recording state | recording watchdog: is Frigate really recording? (see below) |

The performance values (version, uptime, CPU load, memory, inference time per detector, GPU load,
storage, and per camera frames/s, detections/s, connection quality, reconnects and skipped frames
in the last hour) are shown in the form under **Overview**, fetched fresh from Frigate. Tick
“Performance values additionally as variables” to archive them.

With a Frigate address the snapshot of every detection arrives in full camera resolution. Without
it FrigateHub uses the image Frigate sends via MQTT: a crop around the object (default 270 px high,
see `mqtt:` per camera in Frigate).

**Tile:** The instance can be placed directly in the tile visualization. It shows the live image
(optionally with boxes around detected objects), a red frame on alert, the counters and the latest
events with thumbnails. Tapping an event shows snapshot and clip — the whole period with all objects —
and below it the course per object as in Frigate (detected, entered zone, stationary, active, left);
tapping an entry jumps to that moment in the video. Tapping the live image enlarges
it; detection, recording and snapshots can be switched directly. The instance fetches the images
from Frigate itself and passes them on via its own WebHook, so the browser does not need to reach
Frigate. Every request needs a secret key of the instance, which can be renewed in the “Tile” panel.

Also in the tile:
- **Warnings** at the top if camera, detection, recording or snapshots are off in Frigate.
- **Events:** a dot marks unseen ones; opening marks them as reviewed in Frigate. ☆ keeps an event
  permanently, 💾 creates an export in Frigate.
- **📅 Archive:** all events of a day, filterable by alert, detection, unseen, AI suspicion and
  object. “🎞 Recording” plays the recording from a time of day (1–30 min).
- **Date and time** at the top right, running along with live video.
- **PTZ:** if Frigate can pan or zoom the camera, the enlarged live view shows a control pad with presets.

**Recording watchdog:** Frigate keeps reporting “running” even when it no longer stores anything –
for example when the USB disk with the recordings disconnects. The watchdog in the **Frigate server**
instance therefore checks every minute via Frigate's API (needs the Frigate address):

| Check | How it is detected |
|---|---|
| Frigate does not respond | no API response for 3 minutes |
| Frigate is frozen (from 0.39) | Frigate still answers, but its statistics have stood still for 5 minutes: no detection, no new events |
| Signed out (from 0.39) | Frigate has rejected the sign-in for 3 minutes, the watchdog sees nothing; sign in again in the instance |
| Write errors | new errors while storing recordings in Frigate's log (from 3 per check); on port 8971 the Frigate user needs the “admin” role |
| Recording storage changed | size or type of the storage below `/media/frigate/recordings` differs from the remembered state |
| Alert without recording | an alert ended 2 minutes ago and has no recording |
| Continuous recording stalled | newest recording older than 5 minutes (only cameras with continuous recording) |

If you like, the watchdog restarts a frozen Frigate itself (checkbox, off by default, at most once per
hour). This only works if Docker starts Frigate again by itself (`restart: unless-stopped`).

Notifications go to the tile visualization, WebFront or e-mail: on every new fault, as a daily
reminder and as all-clear. After an intended disk change click “Accept current storage”.

**Overview of all cameras with timeline (from 0.24):** The **Frigate server** instance is also a tile for all
cameras: a grid with the live images, each camera large (live video if the camera instance supports it) and a
timeline with one lane per camera — grey = recording, blue = detection, red = alert. Zoom 24 h, 6 h, 1 h, 10 min
(also mouse wheel and two fingers), drag to go back in time. Tap a lane to play that camera's recording from
that moment, tap an event to play it; “● Live” returns to live. On a new alert the tile shows the camera large
for 60 seconds. Also available as a standalone page for IPSView.

**Follow a person (from 0.25):** Tapping an event with a person follows that person from camera to camera
automatically; the path is shown above the video and outlined in the timeline. During any other playback,
“👣 Follow person” starts from the current moment. With several people at the same time, a recognized face
decides first, then appearance (only with Frigate's **semantic search** enabled), otherwise time — the section
is then marked “?”. Without a face the assignment is a good guess, not a certainty.

**Events (from 0.34):** “🗂 Events” in the header shows all events of the cameras in the current view within the
timeline window as preview images, newest first, optionally all, alerts only or not seen yet. A tap plays the event;
during playback ◀ ▶ jump to the earlier or later event, “🗂 Back to events” returns to the list. ◀ ▶ also exist in the
large view of the camera tile (event bar or archive).

**Arrange (from 0.27, views from 0.29):** “⚙ Arrange” in the tile header. Per **view** you set:
- the **order** by dragging (mouse) or ◀ ▶ (touch),
- the **field size** per camera: 1 × 1, wide 2 × 1 and 3 × 2, tall 1 × 2 and 2 × 3, large 2 × 2 and 3 × 3,
- the **grid:** automatic (columns adapt to the width) or fixed 1 × 1 to 6 × 6 (columns × rows, the fields share the
  tile height; more cameras can be scrolled),
- **hidden cameras** (👁), e.g. for an “Outdoor” view,
- the **timeline** at the bottom or vertically on the right of the picture (newest time at the top, one column per
  camera; from 0.30). “Automatic” puts it on the right on wide tiles (from 900 px, clearly wider than high).
  “Off” (from 0.35) hides it in the grid and the event list; the large view keeps it for scrubbing,
- the **★ hotspot field:** a large field that shows the camera you tap and switches by itself to the camera with the
  latest alert while the others stay visible (double-tap a small camera or tap the hotspot to open the large view).
  Without a hotspot the tile jumps into the large view for 60 seconds on an alert, as before.

“+ View” adds further views (up to 12); name them in the name field and switch between them in the tile header; each
device remembers its view. “✓ Done” saves all views in the server instance for everyone who sees the tile. Camera
selection and timeline follow the chosen view.

**PTZ (from 0.26):** For cameras that Frigate reports as PTZ, you aim directly in the picture of the large live
view (camera tile and overview tile): **drag** with the mouse button held (or one finger) to turn the camera in that
direction – the further, the faster –, zoom with the **mouse wheel** or **two fingers**, without switching anything on
(from 0.27). With “🎮 Aim” additionally **click into the picture** – the camera turns to that
point –, **draw a frame** from top left to bottom right to zoom into it (the other way round zooms out), zoom with the
**mouse wheel** or **two fingers**. Next to it zoom −/+ and the positions saved in the camera. Cameras without
movement in the field of view (ONVIF “pt-r-fov”) get arrow buttons to hold. This needs a working ONVIF connection in
Frigate (`onvif:` of the camera, ONVIF with an ONVIF user enabled in the camera; for Hikvision authentication
“Digest&ws-username token”).

**IPSView and browser:** The same interface is available as a standalone page
`http://<Symcon-IP>:3777/hook/frigatehub<ID>?seite=1&k=<key>` – embed it in IPSView as a web page
element. The button “Show address for IPSView” in the “🖥️ Tile and IPSView” panel shows the full
address. Switches can only be operated if this is enabled in the form.

**Live video in the tile:** If Frigate's built-in restream (go2rtc) has a stream for the camera, the
tile plays real video (with sound, if the camera provides it) via WebRTC in the home network:

```yaml
go2rtc:
  streams:
    frontdoor:                                  # name = camera ID in Frigate
      - rtsp://user:{FRIGATE_RTSP_PASSWORD}@192.168.1.30:554/stream1
  webrtc:
    candidates:
      - 192.168.1.20:8555                       # IP of the Frigate host
      - stun:8555
```

Expose port 8555 (TCP and UDP) in Docker. The camera must deliver H.264. Away from home the tile
shows the still image. The video starts muted and at first without any audio track (from 0.36), so devices such as the Echo Show do not pause
playing music; 🔇 reconnects with sound and turns it on. The overview tile always shows live video without sound.

**Push on alert:** In the “🔔 Push and notifications” panel enter one or more targets (tile
visualization, WebFront, or SMTP for e-mail with image). Every new alert then arrives once as a
notification. What counts as an alert is set in Frigate (`review: alerts: labels` / `required_zones`).
Push notifications cannot carry an image – tapping opens the camera tile; an SMTP target sends the
current camera image by e-mail.

**Film after the photo (from 0.22):** “Film for e-mail targets” additionally sends a short **moving
image (GIF)** or **video clip (MP4)** of the alert, 5–60 s starting 3 s before it. A Symcon e-mail
carries exactly one attachment, so the photo still arrives immediately and the film follows as a second
e-mail as soon as Frigate can deliver it (GIF a few seconds after the film length, clip about half a
minute later). The GIF is small and plays directly in most mail programs; the clip has full resolution,
needs recording enabled and is not sent above 15 MB. “Person lying / fall” sends the film too. Off by
default, needs the Frigate address.

`FRIG_MeldungMitSchnappschuss($id, "Text", true)` sends a notification with the current camera image
to the same targets – usable as an action in alarm systems and rules.

Switches only take a value once Frigate confirms it.


## Light on detection

From 0.23 FrigateHub can switch a light on as soon as Frigate detects a person, and back to its previous
state after the run-on time (panel “💡 Light on detection”): either the camera's own white light (Hikvision and
Annke with smart hybrid light or ColorVu, via ISAPI; access taken over from Frigate's configuration with one
click, password stored only in the instance) or any Symcon variable such as the yard light or a dimmer.
Objects, zones, run-on time and “only when dark” (Symcon location) are configurable. Off by default.

## Camera as a sensor

| Variable | Meaning | Frigate needs |
|---|---|---|
| State \<model\> | class from the state classification, e.g. gate `open`/`closed` | state classification (0.17+) |
| \<object\> stationary since, \<zone\>: \<object\> stationary since | time since which e.g. a car is parked in the carport (“-” = none) | object tracking |
| Package removed | a package that was lying there is gone | object `package` |
| \<zone\>: loitering | someone stays longer than N seconds in the zone (default 30 s, people) | zones |
| Recognized person (name), unknown face | who was recognized; time when a face was seen but nobody recognized | face recognition |
| Recognized vehicle, unknown license plate | name from Frigate's known plates, otherwise the plate; time for an unknown plate | license plate recognition |
| Last speed | average of the last measured object | zone with speed estimation |
| Trigger \<name\> | time a semantic trigger fired | semantic search with triggers |
| Spoken text | transcript of what was said at the camera | audio transcription |
| Today: people, cars …, alerts | daily counters, reset at midnight | — |
| Image suspicious, image state | camera covered/dirty, moved, or permanent motion | Frigate address |

The **image check** fetches a small live image every 5 minutes. “Covered/uniform” is checked around the
clock against the learned view of the same hour; a dark image at night is normal. “Moved” is checked only
in daylight (colour image) against the learned daytime views of the same and neighbouring hours, comparing
only the pattern — brightness and contrast do not count (sun, dusk, backlight). Infrared images are not
checked for this. Only three suspicious checks in a row raise a report. After an intended change click
“Learn view anew”.

## Snow on PV modules (from 0.37)

For cameras that see PV modules. In Frigate draw a **zone tightly around the modules** (Settings →
Masks/Zones, no objects needed), click “Query state now” in the camera instance and select the zone in
the panel “❄️ Snow on PV modules”. The variable **“Snow on PV modules”** shows clear, partly covered or
covered.

- Checked every 5 minutes on the live image: share of bright, colourless pixels in the zone (modules are
  dark, snow is white). From 20 % partly, from 60 % covered; a change needs two equal checks in a row
  (against reflections, birds).
- **Only in daylight in the colour image.** At night (infrared) and at dusk there is no observation. The
  variable keeps its last value; for other modules the observation is gone after 15 minutes.
- **Not yet verified on real snow images.** The thresholds are cautious defaults. Feedback with a picture
  is very welcome in the forum.

**For other modules:** `FRIGS_GetObservations($id)` of the server instance returns the observations of all
cameras, read-only (contract `observation` 1.0):

```text
contractVersion "1.0", updatedAt,
areas:        [{areaId (stable), areaType "pv_modules", name (zone), instanceID}],
observations: [{code "snow_pv", value 0|1|2 (clear/partly/covered), confidence 0..1,
                since, checkedAt, validUntil (check + 15 min), source "bild", calibrated false,
                clearedAt (only at 0 after a coverage), perArea [...]}]
```

A missing `snow_pv` means unknown (night, camera gone), not “clear”. With several areas the highest
coverage counts. The PV forecast (NRG-Stack) uses it when switched on there.

## Robots in the image

Frigate often takes a mowing robot outdoors or a vacuum robot indoors for an animal or a person. In the
panel **“Robots in the image”** of every camera instance, choose which robots can appear in the image
(default: none). While an assigned robot is out of its station (and shortly after), FrigateHub does not
report such false detections as an alert — push, OpenHomeAlarm and the “Alert” variable stay quiet,
recording continues. What was not reported is shown in “Not reported (robot)”.

- **Sources:** every robot from the RoboHub module (found automatically, RoboHub with
  `ROBO_GetActivity()`) and Frigate+ with the object `robot_lawnmower`.
- **Never suppressed:** an upright person (taller than wide), a recognized face, vehicles, and anything
  while the robot state is unknown or outdated. When in doubt, FrigateHub alerts.

## Person lying / fall

In the panel **“Person lying / fall”** of every camera instance (off by default), FrigateHub reports when a person lies
on the ground and no longer moves – e.g. after a fall on the stairs, from a ladder or in the garden.

- **Detection:** the person's frame turns flat (width ≥ 1.2 × height) and stays still (Frigate reports “stationary” or
  no movement for 15 s). After the waiting time (default 60 s) this becomes an emergency.
- **Fall:** if the person was upright seconds before and the top of the frame drops clearly, it counts as a fall. If
  the feet drop very fast (≥ 15 % of the image height in 1.5 s – typical for a ladder or stairs), as a fast fall. Then
  15 s are enough.
- **Sounds:** a call for help or an impact from Frigate's audio detection (yell, crying, groan, gasp, thump, bang,
  smash, breaking) also shortens the waiting time to 15 s. These sounds must be listed in Frigate under `audio: listen:`.
- **Zones:** best limited to zones where nobody lies down (stairs, hallway, driveway, garage).
- **Result:** variable “Emergency” (0 all clear, 1 person lying, 2 possible fall, 3 emergency), text in “Emergency: last
  finding”, push to the push targets without minimum interval. `FRIG_NotfallQuittieren($id)` confirms that someone
  takes care of it; when the person stands up again, everything is reset.

**Limits:** a camera sees neither pulse, breathing nor consciousness, and only its field of view. Frigate's model
detects lying people less reliably than standing ones. This is a hint, not an emergency call system. Cameras in living
areas affect privacy – only switch on where everyone concerned agrees.

## Configure Frigate from Symcon

Many settings can be changed without opening Frigate's interface: panel **⚙️ Configure in Frigate**
in the form of every camera instance. It shows Frigate's current state; only what you changed is saved.

- recording on/off, how long alerts, detections, continuous and motion recordings are kept
- what is kept of alerts and detections: everything, only with motion, or while an object is active
  (“only with motion” drops seconds in which someone stands still)
- which object types Frigate detects, which count as alerts and in which zones
- per zone: which objects count (e.g. `car` in the carport) and the loitering time
- snapshots and retention, after how long an object counts as stationary
- license plate and face recognition per camera (if enabled globally in Frigate), sounds

Frigate writes the values to its `config.yml`, validates them and applies them immediately without a
restart; invalid values are rolled back by Frigate and the reason is shown in the form. This needs the
Frigate role “admin” (port 5000 always has it). Drawing zones and masks and adding cameras stay in
Frigate's interface.

## Requirements

- Symcon 9.0 or newer
- Frigate (tested with 0.18.2) sending via MQTT to Symcon:

```yaml
mqtt:
  enabled: true
  host: <IP of the Symcon server>
  port: 1883
  user: "{FRIGATE_MQTT_USER}"          # if the MQTT server requires credentials
  password: "{FRIGATE_MQTT_PASSWORD}"
```

## Setup

1. Install FrigateHub from the Module Store.
2. Create a **Frigate configurator** instance below the MQTT server Frigate sends to.
3. From Symcon 9.1 on, the **setup assistant** opens: enter the IP address of Frigate, sign in if
   necessary, finish with **OK** and **Apply changes**. It finds the port itself and shows the cameras
   found and whether MQTT is switched on in Frigate. The button **🧙 Setup assistant** opens it again later.
   Continue with step 4.
   Without the assistant: enter the Frigate address and apply: `http://192.168.1.20:5000` (no login) or
   `https://192.168.1.20:8971` – then enter Frigate user and password and click **Sign in**.
4. **Create** the cameras you want in the list. The last row **Frigate server** creates the server instance.

Without the configurator: create a **Frigate camera** instance below the MQTT server, enter the
**camera ID** (the name under `cameras:` in Frigate) and, recommended, the Frigate address.

The **Received messages** panel shows what arrives from Frigate. In the **🪟 Form: layout** panel you
choose which sections are expanded, collapsed or hidden and in which order.

### Login via port 8971

If port 5000 is not exposed, use Frigate's web interface on port 8971: enter user and password and
click **Sign in**. The password is only used for this login and is not stored; FrigateHub keeps
Frigate's access token and renews it while Symcon is running. All FrigateHub instances with the same
address share the login. Enable “Verify certificate” only if Frigate has a valid certificate.

## Together with OpenHomeAlarm (optional)

[OpenHomeAlarm](https://community.symcon.de/t/modul-openhomealarm-flexibles-alarmsystem-fuer-symcon/144342)
by Burki24 is an alarm system for Symcon. Neither module requires the other.

- **FrigateHub → OpenHomeAlarm:** each new Frigate alert of a camera is reported to OpenHomeAlarm's
  external alarm event interface (from OpenHomeAlarm 1.423) under a source ID; OpenHomeAlarm decides
  by area and arming mode whether it becomes an alarm.
- **On arming** an area FrigateHub can switch recording and/or detection on (reads `OHA_GetControlState()` only).
- **For other modules** the Frigate server instance offers `FRIGS_GetCameras($id)` (contract 1.1):
  per camera the variables for sensors (alert, detection, motion, people, zone counters, online,
  loitering, sounds, unknown face/plate, sabotage, faults, states), the switches and the notification function.
- `FRIGS_ProfilSetzen($id, "away")` switches a Frigate profile (Frigate 0.18+).

## Store review notes

- **Files:** clips for the tile are stored briefly in the system temp folder and delivered in parts;
  they are removed after 10 minutes and when the instance is deleted.
- **WebHook:** camera and Frigate server register their own hook and remove it on deletion.
- **Frigate password:** not a property; only Frigate's access token is stored (attribute).

## License

PolyForm Noncommercial 1.0.0 — free for private and non-commercial use. For commercial use please
contact dietmar@gureth.eu.

**Private-use limit (from 0.38):** up to 6 FrigateHub camera instances. What counts are the instances
in Symcon, not the cameras in Frigate. From the 7th camera on, a notice appears at the top of the form
and a 30-day trial starts. After that, FrigateHub pauses until a license key is entered: no detections,
switches, messages or images, instance status "Paused", "Camera online" and "Recording OK" are off.
Frigate itself keeps running and keeps alerting (e.g. web push). Seven days before the trial ends and on
the day of the pause, a push message goes to the entered targets. No instance is ever deleted or locked.
The key field is under "Documentation & help"; one key covers all NRG-Stack and FrigateHub modules. Donations are voluntary via [PayPal](https://paypal.me/DietmarGureth).
