# 캐릭터 대시보드

여러 캐릭터와 블로그의 공개 현황을 한 화면에서 확인하는 웹 대시보드입니다. 카드와 상세 화면에서 방문자, 게시물, 댓글 정보를 볼 수 있고, 통계 화면에서는 데이터를 비교할 수 있습니다.

## 주요 기능

- 캐릭터 카드, 검색, 필터(전체, 방문자 있음, 방문자 0, 오늘 글 없음), 정렬 및 상세 보기
- 블로그별 공개 프로필과 게시물 통계 조회
- 방문자 통계 그래프, 이번 달 글·댓글 그래프, JSON 내보내기
- 서버 세션 로그인 뒤의 카드 화면
- 맥미니 업무 현황. 로그인한 뒤에만 읽고, 공개 입력 주소는 없다

오늘 글 없음은 집계하는 블로그가 있고, 그 블로그의 오늘 글 수를 모두 읽었을 때만 합이 0인 캐릭터입니다. 블로그가 없거나 아직 못 읽은 칸은 이 필터에 넣지 않습니다.

화면은 HTML, CSS, JavaScript로 구성되어 있습니다. `profile.php`는 블로그의 공개 정보를 가져오며, 그래프에는 Chart.js, 아이콘에는 Font Awesome CDN을 사용합니다.

## 로컬 실행

저장소를 복제한 뒤 프로젝트 디렉터리에서 설정 예시를 복사합니다.

```bash
cp js/config.example.js js/config.js
```

`js/config.js`는 화면 기준값만 담습니다. 비밀번호와 캐릭터 파일명은 적지 않습니다. 캐릭터 마크다운은 `characters/`에 넣으면 대시보드가 `.md` 파일을 스스로 읽습니다.

로그인에 쓰는 값은 `.env.example`을 웹 폴더 밖 `/etc/bot_dash.env`로 복사한 뒤 바꿉니다. 프로젝트 안의 `.env`는 읽지 않습니다.

```bash
cp .env.example /etc/bot_dash.env
chmod 600 /etc/bot_dash.env
```

운영 서버에서 이 파일을 다시 올리면 소유자가 바뀝니다. PHP 계정 `apache`만 읽도록 되돌립니다. 계정과 토큰 내용은 바뀌지 않습니다.

```bash
chown apache:apache /etc/bot_dash.env
chmod 600 /etc/bot_dash.env
```

Windows에서는 같은 기본 경로가 드라이브 루트의 `C:\etc\bot_dash.env`입니다.

```powershell
New-Item -ItemType Directory -Force -Path C:\etc | Out-Null
Copy-Item .env.example C:\etc\bot_dash.env
```

`BOTDASH_USER`와 `BOTDASH_PASSWORD`를 채우고, 파일은 UTF-8로 저장합니다. 다른 경로를 쓰려면 그 경로를 `BOTDASH_ENV`에 넣습니다. 컨테이너라면 파일을 두지 않고 같은 이름의 환경 변수를 넘깁니다. 프로세스에 `BOTDASH_USER`와 `BOTDASH_PASSWORD`가 둘 다 있으면 그 값이 파일보다 우선합니다.

Blogger 페이지뷰를 API로 받을 때만 `.env.example`에 주석으로 있는 `BLOGGER_CLIENT_ID_`, `BLOGGER_CLIENT_SECRET_`, `BLOGGER_REFRESH_TOKEN_` 줄을 캐릭터 파일명 접미사로 채웁니다. 예를 들어 `characters/na_nuri.md`는 `BLOGGER_CLIENT_ID_na_nuri`입니다. 블로그 주소는 캐릭터 마크다운에 둡니다.

정적 파일을 확인하려면 다음 명령으로 서버를 실행합니다.

```bash
python3 -m http.server 8080
```

`http://127.0.0.1:8080/login.html`을 엽니다. PHP를 사용할 수 있는 환경에서는 다음 명령으로 실행하면 `profile.php`의 정보 조회 기능도 확인할 수 있습니다.

```bash
php -S 127.0.0.1:8080
```

## 블로거 오늘 방문자

블로거가 알려 주는 숫자는 전체 페이지뷰입니다. 오늘 방문자는 `data/blogger_totals.json`에 적힌 어제 전체에서 지금 전체를 뺀 값입니다. 어제 기록이 없으면 오늘 칸은 0으로 보입니다. 이 파일은 git에 들어가지 않으므로 서버에 따로 둡니다.

웹 PHP가 이 파일을 읽고 쓸 수 있어야 오늘 숫자가 나옵니다. 운영 서버의 PHP 계정은 `apache`이고, 사이트 경로는 `/var/www/html/bot_dash`입니다. 그 폴더에서 권한을 이렇게 맞춥니다.

```bash
sudo chown apache:apache data data/blogger_totals.json
sudo chmod 755 data
sudo chmod 600 data/blogger_totals.json
```

`data`는 소유자가 들어갈 수 있는 755입니다. JSON은 소유자만 읽고 쓰는 600입니다. 기록이 성공할 때마다 프로그램이 JSON을 다시 600으로 되돌립니다. 655는 소유자의 폴더 진입 권한이 빠져서 쓰지 않습니다.

블로거 오늘 계산 로그는 기본적으로 남지 않습니다. 서버 `/etc/bot_dash.env`에 `BOTDASH_COUNT_LOG=1`을 넣으면 `data/blogger_count.log`에 남습니다. `0`이거나 그 줄이 없으면 꺼집니다. 켠 상태에서 `data/`에 쓰지 못하면 `/tmp/botdash-blogger-count.log`에 남고, 집계 응답 헤더 `X-Botdash-Log`가 그 경로입니다.

하루 마감은 브라우저 없이 `visitor_close.php`가 남깁니다. 네이버와 티스토리에는 특정 날짜 방문자를 주는 공개 주소가 없습니다. 네이버의 예전 5일 주소는 빈 응답이고, 티스토리 화면은 오늘·어제·전체만 보여 줍니다. 그래서 23:50에 각 블로그의 오늘 방문자, 오늘 글 수, 오늘 댓글 수를 `data/visitor_days.json`에 적습니다. 네이버는 오늘 방문자, 티스토리는 카운터의 오늘 숫자입니다. 블로거는 전체 페이지뷰를 `data/blogger_totals.json`에 남기고, 어제 마감과의 차이를 같은 파일의 오늘 값으로 적습니다. 글과 댓글은 대시보드와 같이 그날 0시부터 올라온 개수만 셉니다. 읽지 못한 칸은 0으로 적지 않고, 지난 날짜는 고치지 않습니다. 같은 날 다시 돌리면 각 칸의 더 큰 값만 남습니다. 방문자만 있으면 주소 값은 숫자이고, 글이나 댓글이 있으면 `visitors`, `posts`, `comments`를 가진 객체입니다. 못 읽은 칸은 키를 빼 둡니다.

다음 날 대시보드 맨 위에는 어제 방문자 마감이 없는 블로그를 한 줄로 보여 줍니다. 문장은 `어제 마감에 빠짐: 이름 플랫폼`입니다. 어제 방문자가 숫자로 있는 블로그는 빠집니다. 0명인 마감은 빠진 것이 아닙니다.

서버 시계는 한국시간입니다. 마감은 root crontab의 `visitor_close.php` 한 줄입니다. root는 파일 소유자와 상관없이 JSON을 쓸 수 있어서 `apache` crontab은 따로 두지 않습니다. 같은 줄을 두 계정에 넣거나 `blogger_close.php`와 같이 두면 23:50에 블로거를 두 번 읽습니다. `blogger_close.php`는 블로거 전체만 남기는 스크립트로 그대로 두되, 크론에는 넣지 않습니다.

```bash
crontab -l 2>/dev/null | sed '/blogger_close\.php/d; /visitor_close\.php/d' | { cat; echo '50 23 * * * /usr/bin/php /var/www/html/bot_dash/visitor_close.php'; } | crontab -
crontab -l
```

`crontab -l`에 아래 줄이 보이면 등록된 것입니다.

```cron
50 23 * * * /usr/bin/php /var/www/html/bot_dash/visitor_close.php
```

서버가 그 시각에 켜져 있어야 합니다. 시계가 한국시간이 아니면 줄 앞에 `CRON_TZ=Asia/Seoul`을 붙입니다. 첫날 블로거 기록만으로는 오늘 방문자가 나오지 않습니다. 다음 날 23:50 기록부터 어제 마감이 생겨서 블로거 오늘 방문자가 계산됩니다. 통계 탭의 이번 달 방문자·글·댓글 선은 이 파일이 이번 달 기록을 가진 뒤부터 그려지고, 그 전에는 “마감 기록이 없습니다”가 나옵니다. 글과 댓글은 방문자 선과 따로 그립니다. 만든 파일은 `data` 소유자와 같고 권한은 600입니다.

23:50에 서버가 꺼져 있으면 그날 칸은 비어 있습니다. 다음 날 `visitor_fill.php`가 아직 비어 있는 칸만 채웁니다. 이미 적힌 숫자와 0은 바꾸지 않고, 오늘과 그제 이전은 고치지 않습니다. 티스토리 어제 방문자는 카운터의 어제 숫자입니다. 블로거 어제 방문자는 저장된 어제 전체에서 그제 전체를 뺀 값입니다. 아침의 현재 전체 페이지뷰는 어제 방문자로 적지 않습니다. 네이버 어제 방문자는 공개 주소가 없어 비워 둡니다. 글은 네이버·티스토리 RSS와 블로거 피드에서 어제 글을 세고, 블로거 댓글도 어제 0시부터 오늘 0시 전 피드에서 셉니다. 네이버와 티스토리 댓글은 채우지 않습니다. 웹으로 열면 404입니다. 이 저장소를 올리는 것만으로는 서버 crontab이 바뀌지 않습니다. 아침에도 돌리려면 root crontab에 직접 넣습니다.

```cron
10 8 * * * /usr/bin/php /var/www/html/bot_dash/visitor_fill.php
```

## 개인 데이터와 보안

`.gitignore`는 개인 캐릭터 파일, 실제 설정 파일, 통계 데이터를 저장소에서 제외합니다. 공개 저장소에는 실제 계정 정보, 이메일, 비밀번호, 개인 메모 또는 통계를 추가하지 마세요. 예시 설정의 값은 실제 인증 정보로 사용하지 마세요.

비밀번호는 `js/config.js`나 웹에서 열리는 `.env`에 넣지 않습니다. [로컬 실행](#로컬-실행)처럼 `/etc/bot_dash.env`에 `BOTDASH_USER`와 `BOTDASH_PASSWORD`를 두거나, 컨테이너에는 같은 이름의 환경 변수를 넘깁니다. 로그인한 뒤에만 `content.php`가 마크다운과 `stats.json`, `visitor_days.json`을 돌려주고, `profile.php`가 글·댓글 수와 프로필 사진을 가져옵니다. 운영 주소는 `https://nuricarrot.com/bot_dash/`입니다. `http`로 열면 `https`로 넘어가고, 그 연결에서는 로그인 쿠키에 `Secure`가 붙습니다.

## 캐릭터 데이터

캐릭터 파일은 `characters/` 바로 아래의 Markdown 파일입니다. 파일을 넣으면 로그인한 대시보드가 그 목록을 읽어 카드를 만듭니다. 파일명은 영문, 숫자, `_`, `-`만 쓸 수 있고 확장자는 `.md`입니다. 하위 폴더의 파일은 읽지 않습니다. `.md`를 뺀 파일명이 캐릭터 아이디이며, Blogger 환경 변수 접미사도 그 글자입니다.

파일에는 `- 키: 값` 줄이 하나 이상 있어야 합니다. 카드 이름은 `한국어 호칭`이고, 그 줄이 없으면 `이름`, 그것도 없으면 `#` 제목을 씁니다. 이 셋 중 하나는 있어야 카드가 만들어집니다. 아래의 나머지 항목은 없어도 됩니다.

화면이 읽는 항목은 이것뿐입니다. 다른 `- 키: 값` 줄은 운영 메모로 파일에 두어도 되고, 카드와 상세에는 나오지 않습니다. 프로필 사진은 연결된 블로그에서 가져옵니다. 비밀번호는 이 파일에 적지 않습니다.

- `이름`: 카드 이름. `한국어 호칭`이 있으면 호칭이 우선하고, 둘 다 있는데 글이 다르면 `이름`은 소개 앞에 붙습니다.
- `별명`: 카드의 별명.
- `생년월일`: `YYYY-MM-DD`만 받습니다. 그 형식이 아니면 생년월일은 비워 둡니다.
- `성별`: `여자` 또는 `여성`, `남자` 또는 `남성`. 다른 글이면 성별은 비워 둡니다.
- `적용 컨셉`: 소개 글. 이 줄이 없으면 `특이사항`을 소개로 씁니다.
- `사는 지역`: 소개 끝에 `사는 곳: …`으로 붙습니다.
- `블로그·채널 목록`: 한 줄입니다. 블로그는 ` / `로 나누고, 각 조각에 `http` 또는 `https` 주소가 있어야 목록에 들어갑니다. 글에 네이버, 티스토리, Blogger(블로거, 또는 blogspot 주소), 뽐뿌, 클리앙이 있으면 그 이름으로 표시하고, 없으면 `블로그`입니다. `없음` 또는 `(없음)`이면 비웁니다. 주소가 하나라도 있으면 상태는 `활성`이고, 없으면 `미정`입니다.
- `로그인 아이디`: 같은 키를 여러 줄 둘 수 있습니다. `플랫폼: 아이디` 또는 `플랫폼: 이메일`입니다. 끝의 `(메모)`는 메모가 됩니다. `@`가 있으면 이메일로, 없으면 아이디로 읽습니다.
- `루틴 목록`: 한 줄입니다. ` / `로 나누고, 각 조각에서 처음 나오는 `H:MM` 또는 `HH:MM`이 시각입니다. `없음`으로 시작하면 비웁니다.

`characters/example_name.md`처럼 만들 수 있습니다. 아래 값은 가짜입니다.

```md
# 예시
- 이름: 예시
- 별명: 별
- 생년월일: 1990-01-02
- 성별: 여자
- 적용 컨셉: 한 줄 소개
- 사는 지역: 서울
- 로그인 아이디: 네이버: example-id
- 로그인 아이디: 티스토리: example@example.com (메모)
- 블로그·채널 목록: 네이버 블로그, https://blog.naver.com/example-id / 티스토리, https://example.tistory.com
- 루틴 목록: 평일 09:00 글 확인 / 주말 18:30 댓글 확인
```

선택적으로 `data/stats.json`에서 방문자 등 통계를 관리할 수 있습니다.

## 업무 현황

캐릭터·통계 탭 오른쪽의 업무 현황은 맥미니의 실제 작업 상태를 보여 준다. 방문자 수나 발행 글로 상태를 만들지 않는다. 상태 파일이 없거나 검사에 떨어지면 화면은 `연동 대기`다. 예시 JSON을 확정 파일에 넣어 운영 상태처럼 보이게 하지 않는다.

브라우저는 로그인 세션으로 `GET /bot_dash/work_status.php`만 호출한다. 공개 쓰기 API는 없다. JSON 파일을 웹 주소로 열지 않는다. 응답에는 인증값, Notify 기기 ID, 토큰, 연락처, 비밀번호, 서버 안 파일 경로를 넣지 않는다.

맥미니는 작업 상태가 바뀌면 그 내용을 바로 기록한다. 파일 전송은 이전 전송 이후 10초가 지난 뒤에만 하고, 그 사이에 여러 번 바뀌었으면 마지막 상태만 보낸다. 상태가 그대로면 60초마다 heartbeat만 보낸다. 10초 간격과 heartbeat는 `checkedAt`을 바꾸지 않는다. `checkedAt`은 실제로 작업을 확인한 시각이다. 12분 이상 지나면 화면은 `상태 확인 지연`이다. 수신이 3분 이상 끊겨도 같다. 예정 시각이 지났는데 시작이 확인되지 않으면 `시작 확인 중`이다.

형식 예시다. 운영 상태가 아니다.

```json
{
  "version": 1,
  "seq": 12,
  "heartbeat": false,
  "workId": "draft-morning",
  "title": "원고 수정",
  "step": "네이버 공개·색인",
  "kind": "draft",
  "phase": "running",
  "done": 9,
  "total": 16,
  "env": "Mac mini",
  "owner": "내부 작업봇",
  "checkedAt": "2026-12-30T08:32:00+09:00",
  "startAt": "09:00",
  "nextTitle": "체험단",
  "nextAt": "18:00",
  "dayIndex": 8,
  "dayTotal": 9,
  "awaiting": 0,
  "workers": []
}
```

`kind`는 `research`, `draft`, `photo`, `review`, `comment`, `apply`, `other`다. `phase`는 `running`, `waiting`, `attention`, `error`, `scheduled`, `idle`, `done`이다. 시각은 초까지 있고 시간대를 붙인다. `startAt`과 `nextAt`은 `HH:MM`이다. 작업봇은 30개까지다. 31개부터는 거절한다. 허용한 키 외의 필드, 32KiB를 넘는 파일, 이전 순번, 심볼릭 링크는 거절하고 기존 확정 파일은 그대로 둔다.

맥미니에서 보내는 방법이다. 개인키는 맥미니의 송신 프로세스만 읽고, 저장소나 채팅이나 웹 경로에 복사하지 않는다.

```bash
ssh-keygen -t ed25519 -f "$HOME/.ssh/botdash_status" -C botdash-status
sftp -i "$HOME/.ssh/botdash_status" -o IdentitiesOnly=yes botdash-status@SERVER
put work_status.json.upload work_status.json.upload
rename work_status.json.upload work_status.json
```

`SERVER`는 운영 서버 주소다. 임시 이름으로 올린 뒤 `work_status.json`으로 바꾼다. Notify로 보내던 알림은 그대로 둔다. 상태 파일은 바뀐 내용을 바로 기록한 뒤, 이전 전송에서 10초가 지나야 보낸다.

서버 계정과 공개키 등록은 승인한 뒤에 직접 한다. 아래 파일은 안내문이다. 설치 명령이 기존 SSH 설정을 바꾸거나 기존 계정 권한을 넓히지 않는다. root나 일반 관리 계정으로 받지 않는다. 수신 계정은 internal-sftp 만 실행한다. SELinux는 끄지 않는다. enforcing을 유지하고 permissive나 disabled로 바꾸지 않는다.

- 수신 계정 `botdash-status`. 쉘은 `/usr/sbin/nologin`. 비밀번호 로그인은 끈다.
- 검증 계정 `botdash-apply`. 둘 다 그룹 `botdash-xfer`에만 둔다.
- 공개키는 `/var/lib/bot_dash/keys/authorized_keys`에만 둔다. 수신 디렉터리 안에 두지 않는다.
- chroot는 `/var/lib/bot_dash/sftp`이고 root 소유, 쓰기 불가다. 수신 디렉터리는 그 안의 `incoming`이다.
- `deploy/sshd-botdash-status.conf`의 Match만 `sshd_config.d`에 복사한다. 본문 설정 파일 전체를 교체하지 않는다.
- 확정 파일은 `/var/lib/bot_dash/confirmed/work_status.json`이다. 웹 PHP 계정은 읽기만 한다.
- `deploy/botdash-status-apply.service`와 `.path`를 승인한 뒤에 설치한다. 검증은 `bin/work_status_accept.php`만 실행한다.

```bash
sudo install -d -o root -g root -m 755 /var/lib/bot_dash /var/lib/bot_dash/sftp /var/lib/bot_dash/keys
sudo install -d -o botdash-status -g botdash-xfer -m 2770 /var/lib/bot_dash/sftp/incoming
sudo install -d -o botdash-apply -g apache -m 2750 /var/lib/bot_dash/confirmed
sudo install -o root -g root -m 644 /dev/null /var/lib/bot_dash/keys/authorized_keys
```

공개키 한 줄을 `authorized_keys`에 넣는다. 확정 디렉터리 문맥은 `httpd_sys_content_t`로 두고 `restorecon`한다. `httpd_sys_rw_content_t`로 쓰지 않는다. 수신 디렉터리는 웹이 읽지 않는다. 상태 파일은 git에 넣지 않는다.

화면은 처음 열 때와 탭으로 돌아올 때 바로 읽고, 보이는 동안 10초마다 상태 API만 다시 읽는다. 백그라운드 탭에서는 멈춘다. 같은 상태면 다시 그리지 않는다. 탭 오른쪽 카드는 항상 보인다. 기본은 아이콘·제목·오른쪽 표시와 작업·상태 칸이 나오고, 그 제목 줄을 누르면 나머지 칸과 막대가 열리거나 다시 닫힌다. 카드는 응답의 `display`만 그린다. 제목, 아이콘, 오른쪽 표시, 셀의 라벨·값·색, 진행 막대는 그 객체에 있고 화면에 문구를 고정하지 않는다. 색이나 셀 구성이 바뀌면 웹은 그대로 따라 그린다.

지금 보내는 JSON에는 `display`가 없어도 된다. 서버가 기존 필드로 같은 모양의 `display`를 만든다. 진행 중이면 마지막 셀 라벨은 `다음 작업`이다. 예약·유휴·마감이면 라벨은 `다음 HH:MM`, 값은 `작업명 (순번/전체)`이다. 작업봇이 둘 이상이면 봇마다 `display`를 만들고, 고르면 제목·아이콘·오른쪽 표시·셀·막대가 함께 바뀐다. 맥미니가 최상위 `display`를 직접 보낸 경우(`mirror`: true)에는 폰과 동일한 대표 표시를 기본으로 고정하고 자동 순환하지 않는다. 작업봇 버튼을 눌러 상세 표시를 확인하고 같은 버튼을 다시 누르면 대표 표시로 돌아온다. 동일 업무의 하트비트와 갱신에는 수동 선택을 유지하고, 선택한 봇이 사라지거나 업무가 바뀌면 대표 표시로 돌아온다. 레거시 입력에만 8초마다 순환하며 오류나 답변 대기는 넘기지 않는다. 파생 색상은 답변만 대기하면 주황(#FF9F0A), 다른 승인 작업을 진행하면서 기다리면 노랑(#FFD60A)이다. 확인이 12분 이상 늦거나 수신이 3분 이상 끊기면 보낸 표시 대신 지연 화면을 쓴다. 시작 시각이 지났는데 시작이 확인되지 않으면 시작 확인 화면을 쓴다.

맥미니가 Notify!에 넣는 표시와 같다. 루트와 각 작업봇에 이 객체를 넣으면 서버는 문구를 다시 쓰지 않고 전달한다. 웹도 받은 순서 그대로 그린다. 아이콘, 오른쪽 표시, 진행 막대는 `tint`를 쓰고 셀 값은 각 `color`를 쓴다. 라벨은 중립색이다. 객체가 없으면 위 호환 규칙을 쓴다. 아래는 형식이며 운영 상태가 아니다.

```json
"display": {
  "title": "강도윤 · 체험단 신청 · 공식 접수 검증",
  "icon": "apply",
  "tint": "#30D158",
  "trailing": "4/4",
  "metrics": [
    {"label": "작업", "value": "신청 4건 완료 및 원장 기록", "color": "#30D158"},
    {"label": "다음 12:00", "value": "체험단 선정 (5/12)", "color": "#8E8E93"}
  ],
  "progress": {"steps": 4, "step": 4}
}
```

`tint`와 `color`는 `#RRGGBB` 여섯 자리만 된다. 이름 색, `#fff`, `rgb()`는 거절한다. 예시 색은 정상 작업 `#30D158`, 다른 작업이 계속되는 답변 대기 `#FF9F0A`, 진행이 막힌 답변 대기 `#FFD60A`, 확인된 장애 `#FF453A`, 예정·유휴·지연 `#8E8E93`이다. 웹은 이 다섯 색만 허용하지 않고, 유효한 색 코드는 그대로 칠한다. `icon`은 작업 종류와 `clock`, `plug`, `hourglass`만 된다. `metrics`는 6개까지, 라벨은 40자, 값은 80자, `trailing`은 24자다. 막대가 없으면 `progress`는 null이다. HTML, CSS, 주소, `style` 같은 꾸밈 키, 비밀번호·토큰·경로 키는 거절한다. 파일 상한 32KiB, 작업봇 30개, 순번·로그인 검사는 그대로다.

## 기술 구성

- 프론트엔드: HTML, CSS, JavaScript
- 프로필 및 블로그 정보 조회: PHP
- 그래프: Chart.js
- 아이콘: Font Awesome


### 전체 남은 업무 카드

현재 업무 카드는 그대로 두고 전체 업무 요약을 데스크톱에서 그 왼쪽, 모바일에서 바로 아래에 표시한다. 두 카드 헤더 오른쪽의 화살표로 접힘/펼침을 확인할 수 있고 버튼은 키보드로도 조작한다. 전체 업무 기본은 현재 업무 카드와 같은 높이의 한 줄 두 칸(헤더와 동적 순서 상위 두 분류)이고, 헤더를 누르면 두 열·세 행의 최대 여섯 분류와 상태별 개수를 확인할 수 있다. 개별 캐릭터·플랫폼별 상세 버튼이나 내용은 그리지 않고 두 열을 유지한다. 넓은 데스크톱에서는 전체 업무 카드 폭을 약 500~540px로 넓히고 현재 상태 카드는 400px로 유지한다. 모바일에서는 현재 업무 카드만 방문자 헤더 바로 아래에 고정되고 전체 업무 카드와 탭은 본문과 함께 스크롤된다. 보류만 있는 분류는 분수 없이 보류 건수를 한 번 표시한다. 좁은 모바일은 각 셀의 제목과 값을 위아래로 왼쪽 정렬하며 분수와 상태 문구는 단어 중간에서 나누지 않는다. 자료가 미확인일 때는 헤더에 전체 미확인을 표시하고 빈 그리드를 유지하며 별도 안내 행은 만들지 않는다. Notify! 라이브 액티비티를 추가하지 않는다. 기존 발신기는 그대로 동작하며, 전체 업무 데이터가 없거나 수신이 지연되면 미확인으로 표시한다.

현재 상태와 같은 인증된 파일 전달 경로에서 최상위 선택 필드 `remainingWork`를 사용할 수 있다. 사이트를 먼저 업데이트하고 나서 발신기의 선택적 새 필드를 활성화한다. 운영 수량을 사이트가 추측하거나 만드는 것은 아니며, 송신기는 확인된 작업의 안정적인 식별자와 실제 상태를 전달해야 한다. 예시는 형식 설명용이다.

```json
{
  "version": 1,
  "scope": "demo-2026-12-31",
  "revision": 3,
  "currentCategory": "publish",
  "queue": ["publish","comments","selection","campaign","review","revision"],
  "coverage": {"selection":"partial","campaign":"known","review":"unknown","publish":"known","comments":"known","revision":"unknown"},
  "tasks": [
    {"id":"demo-publish-1","category":"publish","status":"completed","title":"예시 원고","character":"테스트 캐릭터","platform":"네이버","kind":"일상글"},
    {"id":"demo-publish-2","category":"publish","status":"running","title":"예시 원고","character":"테스트 캐릭터","platform":"티스토리","kind":"정보글"}
  ]
}
```

- 여섯 분류는 `selection`(체험단 선정 확인), `campaign`(체험단 조사·신청), `review`(리뷰·정산), `publish`(글 발행), `comments`(댓글 관리), `revision`(원고 수정)이다. `queue`는 여섯 분류를 중복 없이 한 번씩 담은 실제 우선순위다. `currentCategory`는 실제 `running` 또는 `waiting` 행이 있는 현재 실행 분류를 명시하고 없으면 빈 문자열이다. 표시 순서는 현재 실행, 그 외 실제 실행, 큐의 남은 예정·질문·오류 업무, 보류·미확인·완료 순이다. 정렬하고 나서 1~6번을 부여한다.
- `scope`와 작업 `id`는 100자 이하 영문·숫자·콜론·밑줄·하이픈이며 첫 글자는 영문·숫자다. `revision`은 같은 범위에서 1~2147483647 단조 증가 정수다. 완료는 같은 ID로 `completed`를 유지한다. 다른 업무는 별도 고유 ID를 쓴다. 정확히 같은 중복 ID는 하나로 정규화하고 충돌, 동일 revision 변경, 이전 revision, 완료 ID 재개, 완전 확인 범위의 작업 삭제는 거절한다. 새로운 고정 범위로 넘어가기 전에는 완료 ID를 제외해 분모를 줄이지 않는다.
- 분류별 `coverage`는 `known`(전체 확인), `partial`(일부 확인), `unknown`(미확인)이다. 모르는 전체 분모를 만들지 않고 확인된 범위만 분수로 표시하고 헤더와 접근성 설명에 전체 미확인을 명시한다. 남은 예정 업무의 제목이 모두 같은 HH:MM 시각으로 시작하면 `14/30 · 15시 예정`처럼 표시한다. 시각이 없거나 서로 다르면 `14/30 · 예정`으로 표시한다. 전체는 미확인 상태이며 부분 범위가 모두 완료되어도 전체 완료라고 표기하지 않는다. 완료한 작업은 남은 업무에서 제외하되 분모에는 포함하고, 보류는 별도 개수로 보여주며 진행 분모에서 제외한다. 시작한 현재 작업이 4번째이고 실제 완료 3건이면 4/5 · 진행 중, 하나도 시작하지 않았으면 0/5 · 예정, 완료 작업은 분수 계산에만 남긴다. 미완료 작업이 없는 분류를 숨긴 뒤 현재 분류부터 다시 번호를 붙인다. 모든 분류가 확인되고 남은 작업과 보류가 없을 때만 빈 목록에 전체 완료를 표시한다. 날짜(YYYY-MM-DD)가 있는 scope는 한국 시간으로 이전 날짜면 화면에서 제외한다. 마지막 범위까지 확인하지 못한 경우는 완료로 표시하지 않는다.
- 작업 상태는 `running`·`planned`·`waiting` 정상 실행/예정/간격 대기 초록 #30D158, `answer_blocked` 실제 답변 대기 때문에 멈춤 주황 #FF9F0A, `answer_parallel` 답변 대기 중 다른 승인 업무 진행 노랑 #FFD60A, `error` 확인된 오류 빨강 #FF453A, `held`·`unknown` 회색 #8E8E93, `completed` 완료 초록이다. 전체 업무 카드에서는 명시된 현재 실행 분류의 진행분수와 실제 실행/간격 대기 수량에만 상태색을 적용한다. 나머지 상태와 다른 분류는 중립색으로 나타내되 상태 이름·수량은 정확히 유지한다. 실제 질문·오류는 발신기가 확인해서 넘겨야 한다.
- 각 작업의 `title` 140자, `character` 40자, `platform` 60자, `kind` 40자 이하 비어 있지 않은 표시 문구만 허용한다. URL·HTML·개인 연락처·비밀번호·비밀 정보·원장 원본 내용 등은 보내지 않는다. 최대 120개 작업과 기존 전체 수신/확정 32KiB 제한을 모두 유지하며 전달 범위가 일부면 `partial`로 표시한다.
- `remainingWork`는 기존 인증·검증·원자적 확정 경로를 그대로 타며, 변경 여부 fingerprint에도 포함된다. 변경 시 정상 이벤트와 새 seq/revision, 변경이 없을 때만 기존 heartbeat 규칙을 쓴다. 지연 또는 통신 오류 시 전체 업무는 미확인이다. 기존 현재업무의 `display` 필드는 변경하지 않는다.

테스트: `node tests/remaining-work-test.js`, `node tests/work_status_client_test.js`, `php tests/remaining_work_php_test.php`, `php tests/work_status_test.php`. 브라우저 회귀는 Playwright 설치 환경에서 `node tests/remaining-work-browser-test.js` (선택 `CHROME_BIN`, `BOTDASH_TEST_ARTIFACTS`)로 실제 카드 마크업과 예시 데이터를 검증한다. 예시 미리보기·스크린샷은 임시 파일이며 운영 저장소에 포함하지 않는다.
