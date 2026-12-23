using System;
using System.IO;
using System.Net;
using System.Security.Cryptography;
using System.Text;
using System.Text.RegularExpressions;
using System.Collections.Generic;


static class LegacyUpdater22 {
    public const string Repo="https://github.com/atreyu1968/AtreyuStudio";
    const string Api="https://api.github.com/repos/atreyu1968/AtreyuStudio/releases/latest";
    public sealed class Release {public Version Version;public string Name,Url,Sha,Notes;}
    static HttpWebRequest Request(string address){
        ServicePointManager.SecurityProtocol=(SecurityProtocolType)3072;
        var r=(HttpWebRequest)WebRequest.Create(address);r.UserAgent="AtreyuStudio-Desktop/2.2";r.Timeout=15000;r.ReadWriteTimeout=30000;r.AllowAutoRedirect=true;
        return r;
    }
    static string ReadText(string url,int max){
        using(var response=Request(url).GetResponse())using(var stream=response.GetResponseStream())using(var memory=new MemoryStream()){
            var buffer=new byte[4096];int n;while((n=stream.Read(buffer,0,buffer.Length))>0){if(memory.Length+n>max)throw new IOException("Respuesta de actualización demasiado grande.");memory.Write(buffer,0,n);}
            return Encoding.UTF8.GetString(memory.ToArray());
        }
    }
    static string Get(Dictionary<string,object> d,string key){object v;return d.TryGetValue(key,out v)&&v!=null?Convert.ToString(v):"";}
    public static Release Parse(string json,Version current){
        var d=(Dictionary<string,object>)JsonReader.Parse(json);
        if(Get(d,"draft")=="True"||Get(d,"prerelease")=="True")return null;
        string tag=Get(d,"tag_name");
        if(!Regex.IsMatch(tag,@"^v?\d+\.\d+\.\d+$"))throw new IOException("La publicación no tiene una etiqueta de versión estable válida.");
        var version=Version.Parse(tag.TrimStart(new char[] { 'v' }));
        // Normalise revision, which may be -1 in tag versions.
        if(new Version(version.Major,version.Minor,version.Build)<=new Version(current.Major,current.Minor,current.Build))return null;
        string name="Atreyu_EPUB_Studio_Setup_"+version.ToString(3)+"_Windows_x64.exe";
        string prefix=Repo+"/releases/download/"+tag+"/";
        object[] assets=d["assets"] as object[];
        if(assets==null)throw new IOException("La publicación no contiene archivos.");
        foreach(object asset in assets){
            var a=asset as Dictionary<string,object>;
            if(a==null||Get(a,"name")!=name)continue;
            string url=Get(a,"browser_download_url"),digest=Get(a,"digest");
            if(url!=prefix+name||!Regex.IsMatch(digest,@"^sha256:[a-fA-F0-9]{64}$"))throw new IOException("La publicación no tiene un instalador verificable mediante SHA-256.");
            string notes=Get(d,"body");if(notes.Length>800)notes=notes.Substring(0,800)+"…";
            return new Release{Version=version,Name=name,Url=url,Sha=digest.Substring(7).ToLowerInvariant(),Notes=notes};
        }
        throw new IOException("La publicación no contiene el instalador Windows x64 esperado: "+name);
    }
    public static Release Check(Version current){
        try{return Parse(ReadText(Api,2097152),current);}
        catch(WebException e){var r=e.Response as HttpWebResponse;if(r!=null&&r.StatusCode==HttpStatusCode.NotFound){r.Close();return null;}throw;}
    }
    public static string Download(Release release){
        string folder=Path.Combine(LibraryLocation.Profile,"updates");Directory.CreateDirectory(folder);
        string dest=Path.Combine(folder,release.Name),tmp=dest+"."+Guid.NewGuid().ToString("N")+".download";
        try{
            using(var response=Request(release.Url).GetResponse())using(var input=response.GetResponseStream())using(var output=new FileStream(tmp,FileMode.CreateNew,FileAccess.Write,FileShare.None)){
                var buffer=new byte[65536];int n;long size=0;while((n=input.Read(buffer,0,buffer.Length))>0){size+=n;if(size>262144000)throw new IOException("El instalador supera el tamaño permitido.");output.Write(buffer,0,n);}
            }
            string hash;using(var h=SHA256.Create())using(var file=File.OpenRead(tmp))hash=BitConverter.ToString(h.ComputeHash(file)).Replace("-","").ToLowerInvariant();
            if(hash!=release.Sha)throw new IOException("La integridad SHA-256 no coincide. No se ejecutará el instalador.");
            if(File.Exists(dest))File.Delete(dest);File.Move(tmp,dest);return dest;
        }finally{if(File.Exists(tmp))File.Delete(tmp);}
    }
}
