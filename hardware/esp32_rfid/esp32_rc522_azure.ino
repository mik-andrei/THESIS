/**
 * ESP32 + MFRC522 (RC522) Standalone Wi-Fi RFID Scanner -> Azure Cloud API
 * -------------------------------------------------------------------------
 * Use this sketch if your RFID reader is an MFRC522 wired over SPI to an ESP32
 * instead of a USB RFID reader plugged into the laptop.
 *
 * Wiring (ESP32 -> RC522):
 *   SDA (SS) -> GPIO 5
 *   SCK      -> GPIO 18
 *   MOSI     -> GPIO 23
 *   MISO     -> GPIO 19
 *   RST      -> GPIO 22
 *   3.3V     -> 3.3V (DO NOT connect RC522 to 5V)
 *   GND      -> GND
 */

#include <WiFi.h>
#include <WiFiClientSecure.h>
#include <HTTPClient.h>
#include <SPI.h>
#include <MFRC522.h>

const char* WIFI_SSID     = "YOUR_SCHOOL_WIFI";
const char* WIFI_PASSWORD = "YOUR_WIFI_PASSWORD";

// Your public Azure Web App endpoint (HTTPS)
const char* API_SCAN_URL  = "https://your-thesis-app.azurewebsites.net/api/scan.php";
const char* API_KEY       = "change_this_to_a_long_random_hex_secret_key";

// Configure as "GATE" or "SUBJECT"
const char* SCAN_MODE     = "GATE";
const int   SUBJECT_ID    = 0; // Set >0 when SCAN_MODE is "SUBJECT"
const char* DEVICE_ID     = "ESP32-GATE-01";

#define SS_PIN  5
#define RST_PIN 22
#define BUZZER_PIN 4

MFRC522 rfid(SS_PIN, RST_PIN);

void beep(int durationMs) {
  digitalWrite(BUZZER_PIN, HIGH);
  delay(durationMs);
  digitalWrite(BUZZER_PIN, LOW);
}

void setup() {
  Serial.begin(115200);
  pinMode(BUZZER_PIN, OUTPUT);
  SPI.begin();
  rfid.PCD_Init();

  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
  Serial.print("Connecting to Wi-Fi");
  while (WiFi.status() != WL_CONNECTED) {
    delay(400);
    Serial.print(".");
  }
  Serial.println("\nConnected! IP: " + WiFi.localIP().toString());
}

void loop() {
  if (!rfid.PICC_IsNewCardPresent() || !rfid.PICC_ReadCardSerial()) {
    return;
  }

  String uidHex = "";
  for (byte i = 0; i < rfid.uid.size; i++) {
    if (rfid.uid.uidByte[i] < 0x10) uidHex += "0";
    uidHex += String(rfid.uid.uidByte[i], HEX);
  }
  uidHex.toUpperCase();
  Serial.println("Tapped RFID UID: " + uidHex);

  rfid.PICC_HaltA();
  rfid.PCD_StopCrypto1();

  if (WiFi.status() == WL_CONNECTED) {
    WiFiClientSecure client;
    client.setInsecure(); // Uses TLS encryption to Azure App Service

    HTTPClient https;
    if (https.begin(client, API_SCAN_URL)) {
      https.addHeader("Content-Type", "application/json");
      https.addHeader("X-API-Key", API_KEY);

      String body = "{\"rfid_uid\":\"" + uidHex + "\","
                  + "\"scan_mode\":\"" + String(SCAN_MODE) + "\","
                  + "\"subject_id\":" + String(SUBJECT_ID) + ","
                  + "\"device_id\":\"" + String(DEVICE_ID) + "\"}";

      int code = https.POST(body);
      String resp = https.getString();
      Serial.printf("HTTP %d -> %s\n", code, resp.c_str());

      if (code == 200) {
        beep(120);
      } else {
        beep(80); delay(80); beep(80);
      }
      https.end();
    }
  }
  delay(1200);
}
