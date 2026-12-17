# Stud.IP Role Provider in Opencast

## Arbeitsweise

Der Stud.IP User Provider in Opencast ist zugleich ein **User Provider und Role Provider**. Das Stud.IP-Plugin meldet Benutzer über einen signierten LTI-Aufruf bei Opencast an. Für deren Berechtigungen fragt Opencast die API des Plugins ab:

```text
GET https://studip.me/plugins.php/opencastv3/api/opencast/user/<Benutzername>?token=<API-Token>
```

Bei LTI hat der Benutzername die Form `lti:<Instanz-ID>:<Stud.IP-Benutzer-ID>`, wenn dieser entsprechend der Installationsanleitung konfiguriert ist. Das Plugin liefert Name, E-Mail und Rollen anhand der Stud.IP-Berechtigungen zurück, beispielsweise:

- `<Veranstaltungs-ID>_Instructor` oder `<Veranstaltungs-ID>_Learner` für Veranstaltungsrechte;
- Video- und Playlistrollen für individuelle Freigaben, etwa `ROLE_EPISODE_<Video-ID>_READ`;
- `ROLE_ADMIN` für Stud.IP-Root-Benutzer, die damit auch Opencast administrieren können.

Opencast übernimmt diese Rollen und ergänzt `ROLE_GROUP_STUDIP`. Der Zugriff ergibt sich aus den Rollen und den Zugriffslisten (ACLs) der Medien beziehungsweise dem aktivierten Zugriff über Episode-ID-Rollen. Die Rollen werden bei Bedarf abgefragt und zwischengespeichert: standardmäßig bis zu 1.000 Benutzer für 60 Minuten. Mit der unten gezeigten Einstellung beträgt die Cache-Dauer eine Minute; Rechteänderungen können entsprechend verzögert ankommen. Details stehen im [Opencast-Provider-Quelltext](https://github.com/opencast/opencast/blob/develop/modules/userdirectory-studip/src/main/java/org/opencastproject/userdirectory/studip/StudipUserProviderInstance.java) und in der [Rollenberechnung des Plugins](../lib/Routes/Opencast/UserRoles.php).

## Einrichtung

Die vollständige Einrichtung einschließlich OAuth/LTI beschreibt die [Installationsanleitung](https://github.com/elan-ev/studip-opencast-plugin/blob/main/INSTALL.md). Die wesentlichen Einstellungen für den Provider sind:

1. In Opencast den Eintrag `opencast-plugin-userdirectory-studip = on` in `/etc/opencast/org.opencastproject.plugin.impl.PluginManagerImpl.cfg` aktivieren.
2. In `/etc/opencast/org.opencastproject.userdirectory.studip-default.cfg` konfigurieren:

   ```properties
   org.opencastproject.userdirectory.studip.org=mh_default_org
   org.opencastproject.userdirectory.studip.url=https://studip.me/plugins.php/opencastv3/api/
   org.opencastproject.userdirectory.studip.token=HIER_EINEN_GEHEIMEN_TOKEN_EINTRAGEN
   org.opencastproject.userdirectory.studip.cache.expiration=1
   ```

3. In Stud.IP unter **Admin → System → Opencast-Einstellungen** denselben API-Token hinterlegen und dem Plugin die Rolle `nobody` zuweisen. Für die Verbindung Stud.IP → Opencast zusätzlich einen Opencast-Benutzer mit `ROLE_ADMIN` und die passenden LTI-Zugangsdaten konfigurieren. Der API-Token ist ein separates Geheimnis.
4. In Opencast unter **Organisation → Gruppen** die Gruppe `STUDIP` anlegen. In der LTI-Konfiguration `lti.create_jpa_user_reference=false` setzen, damit der Stud.IP-Provider die Benutzer liefert.

Die Konfiguration auf Admin- und Präsentationsknoten berücksichtigen und Opencast anschließend neu starten. Ab Opencast 17 kann der Zugriff über Episode-ID-Rollen zusätzlich in Opencast und im Stud.IP-Plugin aktiviert werden; die nötigen Schritte einschließlich ACL-Neuindexierung stehen in der Installationsanleitung.

## Netzwerk und HTTPS

| Richtung | Zweck | Erforderlicher Zugriff |
| --- | --- | --- |
| Stud.IP → Opencast | API-Zugriffe des Plugins | TCP-Port 443 oder der konfigurierte HTTPS-Port |
| Opencast → Stud.IP | Benutzer- und Rollenabfrage | TCP-Port 443 oder der konfigurierte HTTPS-Port |

Die Hostnamen müssen von den jeweiligen Servern auflösbar und erreichbar sein. Auch die Browser der Benutzer brauchen Zugriff auf die eingebundenen Opencast-Dienste. Bei unterschiedlichen Domains ist außerdem die CORS-Konfiguration aus der Installationsanleitung erforderlich.

### Verteiltes Setup: Admin, Ingest und Worker

Bei mehreren Opencast-Servern richtet sich die Erreichbarkeit nach den dort bereitgestellten Diensten. Für HTTPS gelten jeweils Port 443 beziehungsweise die konfigurierten HTTPS-Ports:

| Opencast-Knoten | Zugriff von Stud.IP bzw. Benutzerbrowsern auf Opencast | Zugriff des Knotens auf Stud.IP |
| --- | --- | --- |
| **Admin** | Der Stud.IP-Server muss die Verwaltungs-APIs erreichen. Browser müssen außerdem die dort genutzten LTI- und Weboberflächen erreichen. | Für Benutzer- und Rollenabfragen durch den Stud.IP-Provider erforderlich. |
| **Ingest** | Der Stud.IP-Server muss den ermittelten Ingest-Endpunkt erreichen; für direkte Browseruploads und Studio muss dieser auch aus den Benutzerbrowsern erreichbar sein. | Erforderlich, wenn der Knoten Stud.IP-Benutzer authentifiziert bzw. deren Rollen über den Provider auflöst, insbesondere bei direkten Uploads mit LTI-Anmeldung. |
| **Worker** | Für reine Verarbeitungsdienste ist kein direkter Zugriff aus Stud.IP oder Benutzerbrowsern erforderlich. | Erforderlich, falls der Worker den Stud.IP-Provider zur Auflösung von Benutzern bzw. Rollen nutzt, etwa bei der Verarbeitung im Benutzerkontext. Die Bezeichnung „Worker“ allein schließt solche Abfragen nicht aus. |

Das Plugin ermittelt Dienstadressen aus der Opencast-Service-Registry. Daher genügt die Freigabe der Admin-Adresse allein nicht, wenn dort andere Hosts für Ingest oder weitere genutzte Dienste angegeben werden. Bei einem Reverse Proxy können diese Dienste über einen gemeinsamen erreichbaren Host bereitgestellt werden; die vom Plugin ermittelten und an Browser ausgegebenen URLs müssen dazu passen. Die Ermittlung des Ingest-Endpunkts beschreibt auch die [Opencast-Dokumentation](https://docs.opencast.org/r/17.x/developer/architecture/capture-agent/capture-agent/).

Falls Wiedergabe und Medienauslieferung auf einem separaten **Präsentationsserver** liegen, müssen die Browser diesen ebenfalls erreichen. Nutzt er den Stud.IP-Provider, benötigt auch er Zugriff auf Stud.IP. Bei kombinierten Knoten, etwa Admin mit Präsentation, gelten die Anforderungen beider Dienste.

**Zertifikatsvertrauen und Provider-Konfiguration auf jedem Knoten einrichten, der Stud.IP-Benutzer oder -Rollen auflöst.** Ein Zertifikatsimport auf dem Admin-Node gilt nicht automatisch für Ingest, Worker oder Präsentationsserver. Die internen Verbindungen zwischen den Opencast-Knoten müssen zusätzlich gemäß der jeweiligen Opencast-Installation freigegeben sein.

Im Testbetrieb kann Stud.IP auch per HTTP auf Opencast zugreifen, üblicherweise über Port 80. Auch der Provider unterstützt eine `http://`-URL für Stud.IP, sofern Server und vorgeschaltete Proxys HTTP zulassen. Dabei werden unter anderem API-Token unverschlüsselt übertragen; HTTP daher nur in abgeschotteten Testumgebungen verwenden.

Bei HTTPS muss insbesondere das Stud.IP-Zertifikat von der Java-Laufzeit von Opencast als vertrauenswürdig anerkannt werden. Ein selbst signiertes Zertifikat wird ohne zusätzlich eingerichtetes Vertrauen abgelehnt. Ebenso muss Stud.IP dem Opencast-Zertifikat vertrauen.

## Testsysteme: Stud.IP-Zertifikat in Opencast hinterlegen

Die folgenden Schritte auf dem **Opencast-Admin-Node** ausführen; `studip.me` und den Port anpassen. Falls weitere Opencast-Knoten den Provider nutzen, das Vertrauen dort ebenfalls einrichten. Das `keytool` muss zur tatsächlich von Opencast verwendeten Java-Laufzeit gehören; bei einem eigens konfigurierten Truststore diesen mit `-keystore <Pfad>` statt `-cacerts` angeben.

**Das Zertifikat muss zeitlich gültig sein und zum Stud.IP-Hostnamen passen:** insbesondere `Subject Alternative Name` (z. B. `DNS:studip.me`) sowie passende Subject-/Common-Name-Angaben. Ein Import behebt weder einen falschen Hostnamen noch ein abgelaufenes Zertifikat.

### Zertifikat abrufen und importieren

```sh
openssl s_client -servername studip.me -connect studip.me:443 </dev/null \
  | sed -ne '/-BEGIN CERTIFICATE-/,/-END CERTIFICATE-/p' > studip_me.pem

keytool -printcert -v -file studip_me.pem
keytool -importcert -v -trustcacerts -alias studip.me -file studip_me.pem -cacerts
```

Vor dem Bestätigen den Fingerabdruck mit dem erwarteten Zertifikat vergleichen. Das Standardpasswort für `cacerts` lautet `changeit`, sofern es nicht geändert wurde. Für Änderungen am Java-Systemspeicher sind entsprechende Schreibrechte nötig. Bei einer privaten CA stattdessen deren geprüftes CA-Zertifikat importieren. Anschließend Opencast neu starten.

### Eintrag löschen

```sh
keytool -delete -alias studip.me -cacerts
# Nur falls ebenfalls unter diesem Alias importiert:
keytool -delete -alias opencast.me -cacerts
```

`-cacerts` wählt den Java-Systemspeicher. Die Varianten `keytool -delete -alias studip.me -trustcacerts` und `keytool -delete -alias opencast.me -trustcacerts` wählen diesen Speicher **nicht** aus; ohne `-keystore` betreffen sie standardmäßig den Benutzer-Keystore (`~/.keystore`). Sie sind daher nur für dort tatsächlich vorhandene Einträge relevant. Siehe die [keytool-Dokumentation](https://docs.oracle.com/en/java/javase/21/docs/specs/man/keytool.html).

## Funktion prüfen

Nach dem Öffnen der Videoseite in Stud.IP im selben Browser `https://opencast.me/info/me.json` aufrufen. Als Provider sollte `studip` erscheinen. Bei fehlenden Rollen zunächst API-URL, Token und Cache-Dauer prüfen; bei HTTPS-Fehlern zusätzlich Zertifikatskette, Hostname und den tatsächlich verwendeten Java-Truststore kontrollieren.
