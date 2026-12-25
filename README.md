# Health Planner

Safari와 iPhone 앱에서 함께 사용하는 건강 습관 기록 프로젝트입니다. PHP 서버는 MySQL에 연결하고, iPhone 앱은 `WKWebView`로 같은 사이트를 엽니다.

## 웹사이트 실행

1. MySQL Community Server를 시작한 다음 새 DB에는 [database/schema.sql](database/schema.sql), [002_diary_and_inquiries.sql](database/migrations/002_diary_and_inquiries.sql), [003_accounts.sql](database/migrations/003_accounts.sql), [004_verified_email_accounts.sql](database/migrations/004_verified_email_accounts.sql)을 순서대로 관리자 계정으로 실행합니다. 기존 DB에는 아직 적용하지 않은 스크립트만 한 번씩 실행합니다.
2. 앱용 DB 계정에 `health_planner` 데이터베이스의 SELECT, INSERT, UPDATE, DELETE 권한을 부여합니다. [config/database.example.ini](config/database.example.ini)를 `config/database.local.ini`로 복사해 접속 정보를 입력하거나 같은 이름의 환경 변수를 지정합니다.
3. XAMPP가 설치된 이 Mac에서는 프로젝트 루트에서 아래 명령으로 Apache와 PHP를 시작합니다.

```sh
./scripts/serve-xampp.sh
```

명령을 실행한 터미널에서 `Ctrl+C`를 누르면 Apache가 종료됩니다. 이 Mac의 MySQL Community Server는 사용자 LaunchAgent로 시작합니다. 프로젝트 Apache가 이미 실행 중이면 브라우저에서 바로 열 수 있습니다. [XAMPP macOS 안내](https://www.apachefriends.org/faq_osx.html)

XAMPP 없이 개발하려면 PHP 8.2 이상과 `pdo_mysql`, `mbstring`이 설치된 환경에서 `php -S localhost:8000 -t public`을 실행할 수 있습니다.

[http://localhost:8000](http://localhost:8000)에서 기록 화면을 엽니다. [상태 API](http://localhost:8000/api/health.php)는 PHP와 MySQL의 연결을 확인합니다. Apache를 사용할 때는 문서 루트를 프로젝트의 `public/`으로 설정하세요. [PHP 내장 웹 서버 문서](https://www.php.net/manual/en/features.commandline.webserver.php)

## 개발 중 변경 사항 반영

iPhone 앱은 Mac에서 실행 중인 PHP 사이트를 읽습니다. PHP, HTML, CSS, JavaScript를 저장한 뒤 Xcode에서 다시 빌드할 필요가 없습니다. XAMPP 개발 설정에서는 열린 화면이 약 3.5초마다 변경을 확인하고, 작성 중인 입력이 있으면 화면을 유지합니다. 처음 적용한 뒤에는 iPhone 앱을 다시 열거나 앱 메뉴로 다른 화면에 한 번 이동하면 됩니다.

PHP 내장 서버에서도 같은 기능을 쓰려면 `HEALTH_PLANNER_DEV_RELOAD=1 php -S localhost:8000 -t public`으로 실행합니다. Xcode로 다시 빌드할 때는 Swift 코드, 앱 권한, 앱에 설정된 서버 주소 등 iOS 앱 자체를 변경했을 때입니다.

## DBeaver에서 조회

MySQL 연결을 선택하고 호스트 `127.0.0.1`, 포트 `3306`, 데이터베이스 `health_planner`를 지정합니다. 이 Mac의 DBeaver에는 조회용 **Health Planner (읽기 전용)**(`health_planner_reader`)과 관리자용 **Health Planner (DBA)**(`health_planner_dba`) 연결을 추가했습니다. [DBeaver 연결 설정 문서](https://dbeaver.com/docs/dbeaver/Create-Connection/)

회원은 `users`에서, 기록은 `food_entries`, `exercise_entries`, `inquiries`에서 조회할 수 있습니다. 각 기록의 `owner_id`는 `users.id`와 연결됩니다. `daily_logs`는 프로젝트 초기 스키마에서 만든 테이블입니다.

## 화면과 칼로리 계산

- **식사 기록**에서 기본 음식(g 입력)과 프랜차이즈 배달 음식(치킨·피자·버거·샌드위치·카페 등 마리/조각/개/잔 단위)을 선택할 수 있습니다. 프랜차이즈 배달 음식은 그램을 직접 입력하지 않아도 공식 영양성분 기준 중량과 칼로리로 수량에 맞춰 자동 계산됩니다. 목록에 없는 음식은 이름과 100g당 칼로리를 직접 입력할 수 있으며, 기본 식품은 USDA 표준 식품 자료를 사용합니다. [USDA SR28](https://www.ars.usda.gov/northeast-area/beltsville-md-bhnrc/beltsville-human-nutrition-research-center/methods-and-application-of-food-composition-laboratory/mafcl-site-pages/sr11-sr28/)
- **운동 기록**에서는 운동 종류, 시간(분), 체중(kg)을 입력합니다. 운동 중 전체 소모량은 `MET × 3.5 × 체중 ÷ 200 × 운동 시간`으로 추정합니다. [2024 Adult Compendium of Physical Activities](https://pacompendium.com/)
- **문의사항**에서 제목과 내용을 등록하고 목록에서 글을 열어 볼 수 있습니다. 문의 글은 사이트 방문자에게 공개됩니다.

식사와 운동 기록의 날짜는 한국 시간 기준입니다. 같은 계정으로 로그인하면 Safari와 iPhone 앱에서 같은 기록을 볼 수 있습니다.

첫 가입 또는 로그인 때 브라우저나 iPhone 앱에 이전 일지 쿠키가 있으면 해당 기기의 기존 식사·운동 기록을 계정에 연결합니다. 기존 기록이 있는 각 환경에서 같은 계정으로 로그인하면 한 계정에서 확인할 수 있습니다. 쿠키에 연결된 이전 기록과 게시물은 그대로 저장됩니다.

## 이메일 가입 및 인증 메일

가입 화면에서 Gmail, 네이버, 카카오, 다음 등 사용 가능한 이메일을 입력한 뒤, 메일로 받은 6자리 인증 코드를 먼저 확인합니다. 인증 코드는 발송 후 10분 동안 유효하며 5번까지 입력할 수 있습니다. 인증이 끝나면 아이디(영문·숫자 시작 3~24자)와 앱에 사용할 비밀번호(12자 이상)를 설정하는 화면으로 이동해 계정을 생성합니다. 이후에는 아이디 또는 이메일과 비밀번호로 로그인할 수 있습니다.

실제 메일을 보내려면 프로젝트 루트에서 `composer install`을 실행하고, [config/mail.example.ini](config/mail.example.ini)를 `config/mail.local.ini`로 복사해 발신 서버 정보를 설정하세요. 같은 이름의 환경 변수도 사용할 수 있습니다. SMTP에서 허용된 발신 주소를 `SMTP_FROM`에 입력하고, 공급자가 안내한 `starttls` 또는 `smtps`와 해당 포트를 사용합니다. 이 설정 파일은 웹 루트 밖에 있고 Git에 포함되지 않습니다. [PHPMailer 공식 문서](https://github.com/PHPMailer/PHPMailer)

## 건강 기록 스키마

테이블의 컬럼은 MySQL의 `VARCHAR`입니다. 날짜는 `YYYY-MM-DD`, 숫자 값은 숫자 문자열로 저장합니다. SQL에서 숫자 비교나 집계를 할 때는 적절한 숫자 타입으로 변환합니다. [MySQL VARCHAR 문서](https://dev.mysql.com/doc/refman/8.4/en/char.html)

초기 `DATE`와 정수 타입의 `daily_logs`가 남아 있다면 [001_daily_logs_varchar.sql](database/migrations/001_daily_logs_varchar.sql)을 한 번 실행합니다. 이 Mac의 개발 DB에는 001부터 004까지 적용했습니다. 새 계정과 기록의 내부 ID는 12자이며 기존 기록 식별자는 유지됩니다.

## iPhone 앱 빌드

Mac에 Xcode가 필요합니다. 시뮬레이터를 사용할 때는 iOS 시뮬레이터 런타임도 설치하세요. 앱의 최소 지원 버전은 iOS 16입니다. [Apple의 시뮬레이터 및 실기기 실행 안내](https://developer.apple.com/documentation/xcode/running-your-app-on-simulated-or-physical-devices)

### 시뮬레이터

1. 위 명령으로 PHP 서버를 실행합니다.
2. Xcode에서 [HybridWeb.xcodeproj](ios/HybridWeb.xcodeproj)를 엽니다.
3. `HybridWeb` 스킴과 iPhone 시뮬레이터를 선택한 다음 **Run**을 누릅니다. Debug 빌드에서 `WebsiteURL`이 비어 있으면 `http://localhost:8000/`을 엽니다.

### 실제 iPhone

1. Mac에 iPhone을 연결합니다. iPhone의 화면 잠금을 해제하고 신뢰 요청을 승인합니다. Xcode가 요청하면 iPhone에서 개발자 모드를 활성화합니다.
2. Xcode의 **Settings → Accounts**에서 Apple 계정을 추가합니다. 프로젝트의 **HybridWeb → Signing & Capabilities**에서 팀을 선택하고 필요한 경우 고유한 Bundle Identifier를 지정합니다.
3. 배포된 PHP 사이트를 사용할 때는 [Info.plist](ios/HybridWeb/Info.plist)의 `WebsiteURL`에 접근 가능한 HTTPS 주소를 입력합니다. 배포 주소를 Debug에서도 사용하려면 로컬 설정 파일을 제거하고 Debug 빌드 설정의 `HEALTH_PLANNER_DEBUG_URL`에 HTTPS 주소를 입력하세요.
4. Xcode에서 iPhone을 실행 대상으로 선택하고 **Run**을 누릅니다.

#### Mac의 로컬 개발 서버 사용

Mac과 iPhone을 같은 Wi-Fi에 연결합니다. Mac의 IP와 iPhone의 IP를 아래 명령에 지정하면 해당 iPhone과 Mac에서만 프로젝트에 접근할 수 있습니다. 맥 브라우저와 기본 시뮬레이터 실행은 `localhost:8000`을 사용합니다.

```sh
HEALTH_PLANNER_BIND_ADDRESS=<Mac의_IP> \
  HEALTH_PLANNER_CLIENT_ADDRESS=<iPhone의_IP> \
  ./scripts/serve-ios-https.sh
```

이 명령은 8443 포트로 HTTPS를 실행하고, 해당 Mac의 개발용 인증서와 주소를 Debug 설정에 기록합니다. 서버가 시작된 뒤 Xcode에서 앱을 다시 빌드합니다. Debug 앱은 이 Mac의 `.local` 인증서를 앱 내부에서 확인합니다. 배포용 Release 앱에는 개발 인증서가 포함되지 않으며, 일반 HTTPS 인증서가 있는 서버를 사용합니다.

PHP는 일반 네트워크에서 HTTPS 연결에만 계정 화면을 제공합니다. 로컬 브라우저와 시뮬레이터의 루프백 연결도 사용할 수 있습니다. 세션을 저장할 기본 위치는 웹 루트 밖 `var/sessions/`이며, 배포 환경에서는 쓰기 가능한 경로를 `HEALTH_PLANNER_SESSION_PATH`로 지정할 수 있습니다.

## 주요 파일

| 파일 | 역할 |
| --- | --- |
| [public/index.php](public/index.php) | 세 화면의 진입점과 요청 처리 |
| [app/views/](app/views/) | 식사, 운동, 문의 화면 |
| [public/assets/app.css](public/assets/app.css) | 반응형 스타일 |
| [public/assets/app.js](public/assets/app.js) | 칼로리 미리보기 |
| [public/api/health.php](public/api/health.php) | PHP와 MySQL 연결 상태 |
| [002_diary_and_inquiries.sql](database/migrations/002_diary_and_inquiries.sql) | 식사, 운동, 문의 테이블 |
| [ios/HybridWeb/WebsiteView.swift](ios/HybridWeb/WebsiteView.swift) | iOS 웹뷰와 탐색 처리 |
| [docs/changes/](docs/changes/) | 날짜별 변경 기록 |

## 변경 기록

프로젝트를 수정할 때마다 한국 시간 기준으로 `docs/changes/YYYY-MM-DD.md`에 변경 내용과 검증 결과를 기록합니다. 같은 날의 작업은 한 파일에 추가합니다.
